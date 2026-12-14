<?php
/** Admin dashboard: today, team week, monthly statistics and employee comparison. */
$today = date('Y-m-d');
$weekAnchor = isValidDate((string)($_GET['week'] ?? '')) ? (string)$_GET['week'] : $today;
$monthKey = isValidMonth((string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : date('Y-m');
$employeeFilter = (int)($_GET['employee'] ?? 0);

$employees = activeEmployees();
$shown = $employeeFilter > 0 ? array_values(array_filter($employees, static fn($e) => (int)$e['id'] === $employeeFilter)) : $employees;

$weekRows = [];
$weekDays = [];
$monthRows = [];
$todayRows = [];
$team = ['week_actual' => 0, 'week_target' => 0, 'week_extra' => 0, 'month' => []];
foreach ($shown as $employee) {
    $id = (int)$employee['id'];
    $week = TimesheetCalculator::week(db(), $id, $weekAnchor);
    $weekRows[] = ['name' => $employee['name'], 'week' => $week];
    foreach ($week['days'] as $i => $day) {
        $weekDays[$i]['date'] = $day['work_date'];
        $weekDays[$i]['actual'] = ($weekDays[$i]['actual'] ?? 0) + (int)$day['worked_minutes'];
        $weekDays[$i]['target'] = ($weekDays[$i]['target'] ?? 0) + $day['target_minutes'];
    }
    $team['week_actual'] += $week['actual_minutes'];
    $team['week_target'] += $week['target_to_date_minutes'];
    $team['week_extra'] += $week['extra_minutes'];

    $month = TimesheetCalculator::month(db(), $id, $monthKey);
    $monthRows[] = ['name' => $employee['name'], 'month' => $month];
    $team['month'][] = $month;

    $current = $monthKey === date('Y-m') ? $month : TimesheetCalculator::month(db(), $id, date('Y-m'));
    foreach ($current['days'] as $day) {
        if ($day['work_date'] === $today) {
            $todayRows[] = ['name' => $employee['name'], 'day' => $day];
        }
    }
}
$teamMonth = TimesheetCalculator::sum($team['month']);
$minutesToday = array_sum(array_map(static fn($r) => (int)$r['day']['worked_minutes'], $todayRows));
$expectedToday = array_filter($todayRows, static fn($r) => $r['day']['target_minutes'] > 0);
$registeredToday = array_filter($todayRows, static fn($r) => $r['day']['worked_minutes'] !== null);
$upcoming = fetchAllRows("(SELECT title, event_date AS item_date, 'event' AS item_type FROM events WHERE event_date BETWEEN ? AND ?)
    UNION ALL (SELECT DISTINCT t.title, t.due_date, 'task' FROM tasks t JOIN task_assignments a ON a.task_id = t.id WHERE a.status = 'pending' AND t.due_date BETWEEN ? AND ?)
    ORDER BY item_date LIMIT 6", [$today, date('Y-m-d', strtotime('+6 days')), $today, date('Y-m-d', strtotime('+6 days'))]);
$overdueTasks = (int)fetchRow("SELECT COUNT(*) AS c FROM task_assignments a JOIN tasks t ON t.id = a.task_id WHERE a.status = 'pending' AND t.due_date < ?", [$today])['c'];
$weekStart = date('Y-m-d', strtotime('monday this week', strtotime($weekAnchor)));
$percentWeek = TimesheetCalculator::percent($team['week_actual'], $team['week_target']);
$weekCellClass = static function (array $day): string {
    if ($day['worked_minutes'] !== null) {
        return $day['status'] === TimesheetCalculator::STATUS_GOOD || $day['is_non_working'] ? 'week-good' : 'week-worked';
    }
    return $day['target_minutes'] > 0 && !$day['is_future'] ? 'week-missing' : 'week-off';
};
?>
<form method="get" class="inline-filter filter-wrap admin-panel">
  <input type="hidden" name="section" value="overview">
  <label><?= e(t('Employee')) ?><select name="employee"><option value="0"><?= e(t('All employees')) ?></option>
    <?php foreach ($employees as $employee): ?><option value="<?= (int)$employee['id'] ?>" <?= (int)$employee['id'] === $employeeFilter ? 'selected' : '' ?>><?= e($employee['name']) ?></option><?php endforeach; ?></select></label>
  <label><?= e(t('Week of')) ?><input type="date" name="week" value="<?= e($weekStart) ?>"></label>
  <label><?= e(t('Month')) ?><input type="month" name="month" value="<?= e($monthKey) ?>"></label>
  <button class="button button-soft"><?= e(t('Apply')) ?></button>
</form>

<div class="admin-stats">
  <article><small><?= e(t('HOURS LOGGED TODAY')) ?></small><strong><?= e(formatMinutes($minutesToday)) ?></strong><span><?= e(t('Across the team')) ?></span></article>
  <article><small><?= e(t('REGISTERED TODAY')) ?></small><strong><?= count($registeredToday) ?> / <?= count($expectedToday) ?></strong><span><?= e(t('Employees expected to work today')) ?></span></article>
  <article><small><?= e(t('OPEN TASKS')) ?></small><strong><?= $pendingTasks ?></strong><span><?= e(t('{count} overdue', ['count' => $overdueTasks])) ?></span></article>
  <article><small><?= e(t('MONTH PERFORMANCE')) ?></small><strong><?= e((string)$teamMonth['performance_percent']) ?>%</strong><span><?= e(formatMonth($monthKey)) ?></span></article>
</div>

<div class="dashboard-overview-grid">
  <section class="analytics-card">
    <div class="analytics-heading"><div><span class="eyebrow"><?= e(t('TODAY')) ?></span><h3><?= e(t('Who has registered')) ?></h3></div><span class="overview-count"><?= count($registeredToday) ?> / <?= count($expectedToday) ?></span></div>
    <div class="attendance-quick-list">
      <?php if (!$todayRows): ?><p class="muted"><?= e(t('No active employees yet.')) ?></p><?php endif; ?>
      <?php foreach ($todayRows as $row): $day = $row['day']; $entered = $day['worked_minutes'] !== null; ?>
        <div class="attendance-quick-row">
          <span class="quick-status <?= $entered ? 'status-entered' : ($day['target_minutes'] > 0 ? 'status-missing' : '') ?>"></span>
          <span class="quick-person"><strong><?= e($row['name']) ?></strong>
            <small><?= $entered ? e(substr((string)$day['arrival_time'], 0, 5) . '–' . substr((string)$day['leaving_time'], 0, 5) . ' · ' . formatMinutes((int)$day['worked_minutes'])) : e($day['target_minutes'] > 0 ? t('Not registered today') : dayOffLabel($day)) ?></small></span>
          <span class="quick-state"><?= $entered ? e(t('Saved')) : ($day['target_minutes'] > 0 ? e(t('Missing')) : e(t('Off'))) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <section class="analytics-card upcoming-card">
    <div class="analytics-heading"><div><span class="eyebrow"><?= e(t('NEXT 7 DAYS')) ?></span><h3><?= e(t('Upcoming reminders')) ?></h3></div><a href="/admin?section=events"><?= e(t('Calendar')) ?> →</a></div>
    <?php if (!$upcoming): ?><p class="muted"><?= e(t('No upcoming tasks or events.')) ?></p><?php endif; ?>
    <div class="upcoming-quick-list">
      <?php foreach ($upcoming as $item): ?>
        <div class="upcoming-quick-row"><span class="upcoming-type"><?= e($item['item_type'] === 'event' ? t('Event') : t('Task')) ?></span><span><strong><?= e($item['title']) ?></strong><small><?= e(formatLongDate($item['item_date'])) ?></small></span></div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<section class="admin-panel weekly-timesheets">
  <div class="panel-heading"><div><span class="eyebrow"><?= e(t('WEEKLY TIMESHEETS')) ?></span><h2><?= e(t('Team week')) ?></h2><p class="muted"><?= e(formatDay($weekStart) . ' – ' . formatDay(date('Y-m-d', strtotime($weekStart . ' +6 days')))) ?></p></div></div>
  <div class="week-team-summary">
    <div><small><?= e(t('TEAM HOURS')) ?></small><strong><?= e(formatMinutes($team['week_actual'])) ?></strong></div>
    <div><small><?= e(t('TARGET DUE')) ?></small><strong><?= e(formatMinutes($team['week_target'])) ?></strong></div>
    <div><small><?= e(t('PROGRESS')) ?></small><strong><?= e((string)$percentWeek) ?>%</strong></div>
    <div><small><?= e(t('EXTRA HOURS')) ?></small><strong><?= e(formatMinutes($team['week_extra'])) ?></strong></div>
  </div>
  <?php $chartMax = 1; foreach ($weekDays as $d) { $chartMax = max($chartMax, $d['actual'], $d['target']); } ?>
  <section class="analytics-card">
    <div class="analytics-heading"><div><span class="eyebrow"><?= e(t('DAILY PERFORMANCE')) ?></span><h3><?= e(t('Hours by day')) ?></h3></div>
      <div class="chart-legend"><span><i class="legend-target"></i><?= e(t('Target')) ?></span><span><i class="legend-actual"></i><?= e(t('Actual')) ?></span></div></div>
    <div class="hours-bar-chart" role="img" aria-label="<?= e(t('Team actual hours and target for each day this week')) ?>">
      <?php foreach ($weekDays as $d): ?>
        <div class="hours-chart-day">
          <div class="hours-chart-values"><strong><?= e(formatMinutes($d['actual'])) ?></strong><small><?= e(formatMinutes($d['target'])) ?></small></div>
          <div class="hours-chart-bars"><span class="hours-bar target-bar" style="height:<?= round($d['target'] * 100 / $chartMax) ?>%"></span><span class="hours-bar actual-bar" style="height:<?= round($d['actual'] * 100 / $chartMax) ?>%"></span></div>
          <span class="hours-chart-label"><?= e(weekdayShort((int)date('N', strtotime($d['date'])))) ?><small><?= e(date('j', strtotime($d['date']))) ?></small></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <div class="weekly-grid-scroll"><table class="weekly-grid">
    <thead><tr><th><?= e(t('Employee')) ?></th>
      <?php foreach ($weekDays as $d): ?><th><span><?= e(weekdayShort((int)date('N', strtotime($d['date'])))) ?></span><small><?= e(formatDay($d['date'])) ?></small></th><?php endforeach; ?>
      <th><?= e(t('Week total')) ?></th></tr></thead>
    <tbody>
      <?php if (!$weekRows): ?><tr><td colspan="9" class="week-empty"><?= e(t('No active employees yet.')) ?></td></tr><?php endif; ?>
      <?php foreach ($weekRows as $row): $week = $row['week']; ?>
        <tr><th class="weekly-employee"><?= e($row['name']) ?></th>
          <?php foreach ($week['days'] as $day): ?>
            <td class="<?= $weekCellClass($day) ?>"><strong><?= $day['worked_minutes'] !== null ? e(formatMinutes($day['worked_minutes'])) : '—' ?></strong>
              <small><?= $day['target_minutes'] > 0 ? e(t('Target')) . ' ' . e(formatMinutes($day['target_minutes'])) : e(dayOffLabel($day)) ?></small></td>
          <?php endforeach; ?>
          <td class="week-total"><strong><?= e(formatMinutes($week['actual_minutes'])) ?></strong><small>/ <?= e(formatMinutes($week['target_to_date_minutes'])) ?> · <?= e((string)$week['performance_percent']) ?>%</small></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="admin-panel monthly-performance">
  <div class="panel-heading"><div><span class="eyebrow"><?= e(t('MONTHLY STATISTICS')) ?></span><h2><?= e(t('Employee comparison')) ?> · <?= e(formatMonth($monthKey)) ?></h2></div>
    <a class="button button-soft" href="/admin?section=reports&amp;month=<?= e($monthKey) ?>"><?= e(t('Full report')) ?> →</a></div>
  <div class="team-month-summary">
    <div><small><?= e(t('ACTUAL HOURS')) ?></small><strong><?= e(formatMinutes($teamMonth['actual_minutes'])) ?></strong></div>
    <div><small><?= e(t('TARGET DUE')) ?></small><strong><?= e(formatMinutes($teamMonth['target_to_date_minutes'])) ?></strong></div>
    <div><small><?= e(t('PERFORMANCE')) ?></small><strong><?= e((string)$teamMonth['performance_percent']) ?>%</strong></div>
    <div><small><?= e(t('EXTRA HOURS')) ?></small><strong><?= e(formatMinutes($teamMonth['extra_minutes'])) ?></strong></div>
  </div>
  <div class="employee-progress-list">
    <?php foreach ($monthRows as $row): $m = $row['month']; $width = $m['target_to_date_minutes'] > 0 ? min(100, round($m['actual_minutes'] * 100 / $m['target_to_date_minutes'])) : 0; ?>
      <div class="employee-progress-row">
        <div class="progress-label"><strong><?= e($row['name']) ?></strong><span><?= e(formatMinutes($m['actual_minutes'])) ?> / <?= e(formatMinutes($m['target_to_date_minutes'])) ?> · <?= e((string)$m['performance_percent']) ?>%
          · <?php foreach ($m['status_counts'] as $status => $count): if ($count): ?><?= e(statusLabel($status)) ?> <?= $count ?>&nbsp; <?php endif; endforeach; ?></span></div>
        <div class="progress-track"><span style="width:<?= $width ?>%"></span></div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="admin-panel"><h2><?= e(t('Quick links')) ?></h2>
  <div class="quick-links">
    <?php foreach (['hours' => t('Corrections'), 'absences' => t('Absences'), 'employees' => t('Employees'), 'reports' => t('Reports'), 'events' => t('Events & workshops')] as $key => $label): ?>
      <a href="/admin?section=<?= e($key) ?>"><?= e($label) ?> <span>→</span></a>
    <?php endforeach; ?>
  </div>
</section>
