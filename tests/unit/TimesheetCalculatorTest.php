<?php

declare(strict_types=1);

/*
 * Pure calculation tests (no database). March 2026: the 1st is a Sunday, 11 March is a public holiday.
 * Weekdays in March 2026: 22. Minus the holiday: 21 working days.
 */

section('TimesheetCalculator (pure)');

$fullTime = [['daily_target_minutes' => 480, 'working_days' => '[1,2,3,4,5]', 'effective_from' => '2026-01-01', 'effective_to' => null]];
$holidays = ['2026-02-16' => 'Lietuvos valstybės atkūrimo diena', '2026-03-11' => 'Lietuvos nepriklausomybės atkūrimo diena'];
$entry = static fn(int $minutes): array => ['worked_minutes' => $minutes, 'arrival_time' => '09:00:00', 'leaving_time' => '17:00:00'];
$dayOf = static function (array $result, string $date): array {
    foreach ($result['days'] as $day) {
        if ($day['work_date'] === $date) {
            return $day;
        }
    }
    throw new RuntimeException("day $date not found");
};

test('8 h employee: 8 h = GOOD JOB, 7 h = INSUFFICIENT, 5 h = NOT GOOD, none = NOT REGISTERED', function () use ($fullTime, $holidays, $entry, $dayOf) {
    $r = TimesheetCalculator::compute('2026-03', $fullTime, [
        '2026-03-02' => $entry(480), '2026-03-03' => $entry(420), '2026-03-04' => $entry(300),
    ], $holidays, [], '2026-03-31');
    assertSame('good', $dayOf($r, '2026-03-02')['status']);
    assertSame('insufficient', $dayOf($r, '2026-03-03')['status']);
    assertSame('low', $dayOf($r, '2026-03-04')['status']);
    assertSame('missing', $dayOf($r, '2026-03-05')['status']);
});

test('status thresholds: exactly 80% is INSUFFICIENT, just below is NOT GOOD, over 100% is GOOD', function () {
    assertSame('insufficient', TimesheetCalculator::statusFor(384, 480));
    assertSame('low', TimesheetCalculator::statusFor(383, 480));
    assertSame('good', TimesheetCalculator::statusFor(600, 480));
    assertSame('missing', TimesheetCalculator::statusFor(null, 480));
    assertSame(null, TimesheetCalculator::statusFor(100, 0));
});

test('monthly target excludes weekends and public holidays', function () use ($fullTime, $holidays) {
    $r = TimesheetCalculator::compute('2026-03', $fullTime, [], $holidays, [], '2026-03-31');
    assertSame(21 * 480, $r['target_minutes']);
    assertSame(null, TimesheetCalculator::compute('2026-03', $fullTime, [], $holidays, [], '2026-03-31')['days'][10]['status'], 'holiday has no status');
});

test('a month containing a holiday and a full sick day gives the correct target', function () use ($fullTime, $holidays, $dayOf) {
    $sick = [['type' => 'sick_leave', 'start_date' => '2026-03-12', 'end_date' => '2026-03-12', 'minutes_per_day' => null]];
    $r = TimesheetCalculator::compute('2026-03', $fullTime, [], $holidays, $sick, '2026-03-31');
    assertSame(20 * 480, $r['target_minutes']);
    $day = $dayOf($r, '2026-03-12');
    assertSame(null, $day['status'], 'sick day is not missing');
    assertTrue($day['is_non_working'], 'sick day is greyed');
});

test('a partial absence reduces that day\'s target by the absence minutes', function () use ($fullTime, $holidays, $entry, $dayOf) {
    $partial = [['type' => 'sick_leave', 'start_date' => '2026-03-13', 'end_date' => '2026-03-13', 'minutes_per_day' => 240]];
    $r = TimesheetCalculator::compute('2026-03', $fullTime, ['2026-03-13' => $entry(240)], $holidays, $partial, '2026-03-31');
    assertSame(21 * 480 - 240, $r['target_minutes']);
    assertSame(240, $dayOf($r, '2026-03-13')['target_minutes']);
    assertSame('good', $dayOf($r, '2026-03-13')['status'], '4 h worked on a 4 h day');
});

test('schedule change mid-month: each day uses the version valid on that date', function () use ($holidays) {
    $schedules = [
        ['daily_target_minutes' => 480, 'working_days' => '[1,2,3,4,5]', 'effective_from' => '2026-01-01', 'effective_to' => '2026-03-15'],
        ['daily_target_minutes' => 240, 'working_days' => '[1,2,3,4,5]', 'effective_from' => '2026-03-16', 'effective_to' => null],
    ];
    $r = TimesheetCalculator::compute('2026-03', $schedules, [], $holidays, [], '2026-03-31');
    assertSame(9 * 480 + 12 * 240, $r['target_minutes']);
    $feb = TimesheetCalculator::compute('2026-02', $schedules, [], $holidays, [], '2026-03-31');
    assertSame(19 * 480, $feb['target_minutes'], 'February keeps the old 8 h target');
});

test('custom working weekdays (Mon, Wed, Fri)', function () {
    $schedules = [['daily_target_minutes' => 120, 'working_days' => [1, 3, 5], 'effective_from' => '2026-01-01', 'effective_to' => null]];
    $r = TimesheetCalculator::compute('2026-03', $schedules, [], [], [], '2026-03-31');
    // Mondays 2,9,16,23,30 (5) + Wednesdays 4,11,18,25 (4) + Fridays 6,13,20,27 (4) = 13 days
    assertSame(13 * 120, $r['target_minutes']);
});

test('no schedule yet (before the employee started) means no target and no NOT REGISTERED', function () use ($dayOf) {
    $schedules = [['daily_target_minutes' => 480, 'working_days' => '[1,2,3,4,5]', 'effective_from' => '2026-03-16', 'effective_to' => null]];
    $r = TimesheetCalculator::compute('2026-03', $schedules, [], [], [], '2026-03-31');
    assertSame(null, $dayOf($r, '2026-03-02')['status']);
    assertSame(0, $dayOf($r, '2026-03-02')['target_minutes']);
    assertSame(12 * 480, $r['target_minutes']);
});

test('hours on weekends and holidays are extra, have no status and are not in actual', function () use ($fullTime, $holidays, $entry, $dayOf) {
    $r = TimesheetCalculator::compute('2026-03', $fullTime, [
        '2026-03-07' => $entry(120), '2026-03-11' => $entry(60), '2026-03-02' => $entry(480),
    ], $holidays, [], '2026-03-31');
    assertSame(180, $r['extra_minutes']);
    assertSame(480, $r['actual_minutes']);
    assertSame(660, $r['total_minutes']);
    assertSame(null, $dayOf($r, '2026-03-07')['status']);
    assertSame(3, $r['entry_count']);
});

test('future days have no status; performance uses only the target already due', function () use ($fullTime, $holidays, $entry, $dayOf) {
    $r = TimesheetCalculator::compute('2026-03', $fullTime, ['2026-03-02' => $entry(480)], $holidays, [], '2026-03-03');
    assertSame(null, $dayOf($r, '2026-03-04')['status']);
    assertSame(2 * 480, $r['target_to_date_minutes']);
    assertSame(50.0, $r['performance_percent']);
    assertSame(21 * 480, $r['target_minutes'], 'full month target is still shown');
});

test('status counts per month', function () use ($fullTime, $holidays, $entry) {
    $r = TimesheetCalculator::compute('2026-03', $fullTime, ['2026-03-02' => $entry(480), '2026-03-03' => $entry(300)], $holidays, [], '2026-03-04');
    assertSame(['good' => 1, 'insufficient' => 0, 'low' => 1, 'missing' => 1], $r['status_counts']);
});

test('month boundaries: February 2028 (leap year) has 29 rows', function () use ($fullTime) {
    assertSame(29, count(TimesheetCalculator::compute('2028-02', $fullTime, [], [], [], '2028-03-31')['days']));
    assertSame(28, count(TimesheetCalculator::compute('2026-02', $fullTime, [], [], [], '2026-03-31')['days']));
});

test('sum() adds months and recomputes the percentage', function () use ($fullTime, $holidays, $entry) {
    $a = TimesheetCalculator::compute('2026-02', $fullTime, ['2026-02-02' => $entry(480)], $holidays, [], '2026-03-31');
    $b = TimesheetCalculator::compute('2026-03', $fullTime, ['2026-03-02' => $entry(480)], $holidays, [], '2026-03-31');
    $sum = TimesheetCalculator::sum([$a, $b]);
    assertSame(960, $sum['actual_minutes']);
    assertSame(40 * 480, $sum['target_minutes']);
    assertSame(round(960 * 100 / (40 * 480), 1), $sum['performance_percent']);
});

test('invalid month format is rejected', function () use ($fullTime) {
    assertThrows(fn() => TimesheetCalculator::compute('2026-13', $fullTime, [], [], [], '2026-01-01'));
    assertThrows(fn() => TimesheetCalculator::compute('March', $fullTime, [], [], [], '2026-01-01'));
});
