<?php
/** Employee dashboard (SPEC Part 6). All figures come from TimesheetCalculator, like the timesheet. */
require_once __DIR__ . '/partials/entry-data.php';

$userId = (int)$user['id'];
$today = date('Y-m-d');
$notice = takeFlash();

$week = TimesheetCalculator::week(db(), $userId, $today);
$year = TimesheetCalculator::year(db(), $userId, (int)date('Y'));
$month = $year['months'][(int)date('n') - 1];
$todayRow = null;
foreach ($month['days'] as $day) {
    if ($day['work_date'] === $today) {
        $todayRow = $day;
    }
}

$entryForm = employeeEntryForm($userId);
if ($error && ($_POST['action'] ?? '') === 'save_entry') {
    $entryForm['values'] = array_merge($entryForm['values'], array_intersect_key($_POST, $entryForm['values']));
}

$openTasks = fetchAllRows("SELECT t.title, t.due_date, t.priority FROM task_assignments a JOIN tasks t ON t.id = a.task_id
    WHERE a.user_id = ? AND a.status = 'pending' ORDER BY t.due_date IS NULL, t.due_date LIMIT 5", [$userId]);
$upcomingEvents = fetchAllRows('SELECT e.title, e.event_date, e.start_time, EXISTS(SELECT 1 FROM event_assignments a WHERE a.event_id = e.id AND a.user_id = ?) AS mine
    FROM events e WHERE e.event_date >= ? ORDER BY e.event_date, e.start_time LIMIT 5', [$userId, $today]);

/** Progress bar width (0-100). */
$bar = static fn(int $actual, int $target): int => $target > 0 ? (int)min(100, round($actual * 100 / $target)) : 0;

renderAppStart($user, t('Dashboard'), 'dashboard');
$firstName = explode(' ', trim($user['name']))[0];
?>
<div class="admin-page-heading">
  <div>
    <span class="eyebrow"><?= e(t('YOUR WORKSPACE')) ?></span>
    <h1><?= e(t('Hello, {name}.', ['name' => $firstName])) ?></h1>
    <p><?= e($todayRow && $todayRow['target_minutes'] > 0
        ? t("Today's target: {hours}", ['hours' => formatMinutes($todayRow['target_minutes'])])
        : t('No target today: {reason}', ['reason' => $todayRow ? dayOffLabel($todayRow) : t('Day off')])) ?></p>
  </div>
</div>
<?php renderAlerts($error, $notice); ?>

<section class="stats-grid">
  <?php foreach ([
      [t('Today'), (int)($todayRow['worked_minutes'] ?? 0), (int)($todayRow['target_minutes'] ?? 0), null],
      [t('This month'), $month['actual_minutes'], $month['target_to_date_minutes'], $month['performance_percent']],
      [t('This year'), $year['actual_minutes'], $year['target_to_date_minutes'], $year['performance_percent']],
  ] as $i => [$label, $actual, $target, $percent]): ?>
    <article class="stat-card <?= $i === 0 ? 'stat-primary' : '' ?>">
      <span class="stat-label"><?= e($label) ?></span>
      <strong><?= e(formatMinutes($actual)) ?></strong>
      <span class="stat-hint"><?= e(t('of {target} due', ['target' => formatMinutes($target)])) ?><?= $percent !== null ? ' · ' . e((string)$percent) . '%' : '' ?></span>
      <div class="progress-track"><span style="width:<?= $bar($actual, $target) ?>%"></span></div>
    </article>
  <?php endforeach; ?>
  <article class="stat-card">
    <span class="stat-label"><?= e(t('Extra hours this month')) ?></span>
    <strong><?= e(formatMinutes($month['extra_minutes'])) ?></strong>
    <span class="stat-hint"><?= e(t('Worked on days without a target')) ?></span>
  </article>
</section>

<div class="content-grid">
  <section class="card entry-card">
    <div class="section-title"><div><span class="eyebrow"><?= e(t('QUICK ENTRY')) ?></span><h2><?= e(t('Record your hours')) ?></h2></div><span class="icon-badge">＋</span></div>
    <?php require __DIR__ . '/partials/entry-form.php'; ?>
  </section>

  <section class="card history-card">
    <div class="section-title"><div><span class="eyebrow"><?= e(t('THIS WEEK')) ?></span><h2><?= e(t('Hours worked vs target')) ?></h2></div>
      <div class="chart-legend"><span><i class="legend-target"></i><?= e(t('Target')) ?></span><span><i class="legend-actual"></i><?= e(t('Worked')) ?></span></div></div>
    <?php $chartMax = 1; foreach ($week['days'] as $d) { $chartMax = max($chartMax, (int)$d['worked_minutes'], $d['target_minutes']); } ?>
    <div class="employee-day-bars" role="img" aria-label="<?= e(t('Your worked hours compared with daily targets')) ?>">
      <?php foreach ($week['days'] as $d): ?>
        <div class="employee-day-column">
          <strong><?= $d['worked_minutes'] === null ? '—' : e(formatMinutes($d['worked_minutes'])) ?></strong>
          <div class="employee-day-track"><span style="height:<?= round((int)$d['worked_minutes'] * 100 / $chartMax) ?>%"></span><i style="bottom:<?= round($d['target_minutes'] * 100 / $chartMax) ?>%"></i></div>
          <small><?= e(weekdayShort($d['weekday'])) ?><b><?= e(date('j', strtotime($d['work_date']))) ?></b></small>
        </div>
      <?php endforeach; ?>
    </div>

    <h3 class="subheading"><?= e(t('Days by status this month')) ?></h3>
    <div class="status-count-row">
      <?php foreach ($month['status_counts'] as $status => $count): ?>
        <span><?= statusTag($status) ?> <strong><?= $count ?></strong></span>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<section class="admin-panel">
  <div class="panel-heading"><div><span class="eyebrow"><?= e(t('YEAR {year}', ['year' => date('Y')])) ?></span><h2><?= e(t('Monthly totals')) ?></h2></div>
    <div class="chart-legend"><span><i class="legend-target"></i><?= e(t('Target')) ?></span><span><i class="legend-actual"></i><?= e(t('Worked')) ?></span></div></div>
  <?php
  // Simple SVG line chart: worked hours and target per month.
  $maxMinutes = 1;
  foreach ($year['months'] as $m) { $maxMinutes = max($maxMinutes, $m['actual_minutes'], $m['target_minutes']); }
  $width = 720; $height = 220; $pad = 30;
  $point = static fn(int $i, int $minutes): string => round($pad + $i * ($width - 2 * $pad) / 11, 1) . ',' . round($height - $pad - $minutes * ($height - 2 * $pad) / $maxMinutes, 1);
  $actualPoints = []; $targetPoints = [];
  foreach ($year['months'] as $i => $m) {
      $targetPoints[] = $point($i, $m['target_minutes']);
      if ($m['month'] <= date('Y-m')) { $actualPoints[] = $point($i, $m['actual_minutes']); }
  }
  ?>
  <svg class="line-chart" viewBox="0 0 <?= $width ?> <?= $height ?>" role="img" aria-label="<?= e(t('Monthly worked hours compared with targets')) ?>">
    <line x1="<?= $pad ?>" y1="<?= $height - $pad ?>" x2="<?= $width - $pad ?>" y2="<?= $height - $pad ?>" class="axis"/>
    <polyline points="<?= e(implode(' ', $targetPoints)) ?>" class="line-target"/>
    <polyline points="<?= e(implode(' ', $actualPoints)) ?>" class="line-actual"/>
    <?php foreach ($year['months'] as $i => $m): [$x] = explode(',', $point($i, 0)); ?>
      <text x="<?= $x ?>" y="<?= $height - 8 ?>" text-anchor="middle"><?= e(monthShort($i + 1)) ?></text>
      <?php if ($m['month'] <= date('Y-m')): [$px, $py] = explode(',', $point($i, $m['actual_minutes'])); ?>
        <circle cx="<?= $px ?>" cy="<?= $py ?>" r="3.5" class="dot-actual"><title><?= e(formatMonth($m['month']) . ': ' . formatMinutes($m['actual_minutes']) . ' / ' . formatMinutes($m['target_minutes'])) ?></title></circle>
      <?php endif; ?>
    <?php endforeach; ?>
  </svg>
</section>

<div class="dashboard-overview-grid">
  <section class="analytics-card">
    <div class="analytics-heading"><div><span class="eyebrow"><?= e(t('TASKS')) ?></span><h3><?= e(t('Open tasks')) ?></h3></div><a href="/tasks"><?= e(t('All tasks')) ?> →</a></div>
    <?php if (!$openTasks): ?><p class="muted"><?= e(t('No open tasks. Nice work!')) ?></p><?php endif; ?>
    <div class="upcoming-quick-list">
      <?php foreach ($openTasks as $task): $overdue = $task['due_date'] !== null && $task['due_date'] < $today; ?>
        <div class="upcoming-quick-row"><span class="upcoming-type <?= $task['priority'] === 'high' ? 'tag-high' : '' ?>"><?= e(t(appSettings()['task_priorities'][$task['priority']])) ?></span>
          <span><strong><?= e($task['title']) ?></strong><small class="<?= $overdue ? 'text-danger' : '' ?>"><?= e($task['due_date'] ? t('Due {date}', ['date' => formatDay($task['due_date'])]) : t('No due date')) ?><?= $overdue ? ' · ' . e(t('Overdue')) : '' ?></small></span></div>
      <?php endforeach; ?>
    </div>
  </section>
  <section class="analytics-card upcoming-card">
    <div class="analytics-heading"><div><span class="eyebrow"><?= e(t('CALENDAR')) ?></span><h3><?= e(t('Upcoming events')) ?></h3></div><a href="/events"><?= e(t('Calendar')) ?> →</a></div>
    <?php if (!$upcomingEvents): ?><p class="muted"><?= e(t('No upcoming events.')) ?></p><?php endif; ?>
    <div class="upcoming-quick-list">
      <?php foreach ($upcomingEvents as $event): ?>
        <div class="upcoming-quick-row"><span class="upcoming-type"><?= (int)$event['mine'] ? e(t('Mine')) : e(t('Team')) ?></span>
          <span><strong><?= e($event['title']) ?></strong><small><?= e(formatLongDate($event['event_date'])) ?><?= $event['start_time'] ? ' · ' . e(substr($event['start_time'], 0, 5)) : '' ?></small></span></div>
      <?php endforeach; ?>
    </div>
  </section>
</div>
<?php renderAppEnd();
