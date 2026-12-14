<?php
/** Employee timesheet: spreadsheet-style month view, or year view (?view=year). */
require_once __DIR__ . '/partials/entry-data.php';

$userId = (int)$user['id'];
$notice = takeFlash();
$view = ($_GET['view'] ?? '') === 'year' ? 'year' : 'month';
$monthKey = isValidMonth((string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : date('Y-m');
$yearNumber = (int)($_GET['year'] ?? date('Y'));
if ($yearNumber < 2000 || $yearNumber > 2100) {
    $yearNumber = (int)date('Y');
}

$entryForm = employeeEntryForm($userId, isset($_GET['edit']) ? (string)$_GET['edit'] : null);
if ($error && ($_POST['action'] ?? '') === 'save_entry') {
    $entryForm['values'] = array_merge($entryForm['values'], array_intersect_key($_POST, $entryForm['values']));
}

renderAppStart($user, t('Timesheet'), 'timesheet');
?>
<div class="admin-page-heading">
  <div>
    <span class="eyebrow"><?= e(t('TIMESHEET')) ?></span>
    <h1><?= e($view === 'year' ? t('Year {year}', ['year' => $yearNumber]) : formatMonth($monthKey)) ?></h1>
    <p><?= e(t('You can add or change your own entries for the last {days} days. Older corrections are made by the administrator.', ['days' => appSettings()['employee_edit_window_days']])) ?></p>
  </div>
  <div class="event-tabs">
    <a class="<?= $view === 'month' ? 'active' : '' ?>" href="/timesheet?month=<?= e($monthKey) ?>"><?= e(t('Month')) ?></a>
    <a class="<?= $view === 'year' ? 'active' : '' ?>" href="/timesheet?view=year&amp;year=<?= e(substr($monthKey, 0, 4)) ?>"><?= e(t('Year')) ?></a>
  </div>
</div>
<?php renderAlerts($error, $notice); ?>

<?php if ($view === 'year'):
    $year = TimesheetCalculator::year(db(), $userId, $yearNumber); ?>
  <section class="admin-panel">
    <form method="get" class="inline-filter"><input type="hidden" name="view" value="year">
      <label><?= e(t('Year')) ?><input type="number" name="year" min="2000" max="2100" value="<?= $yearNumber ?>"></label>
      <button class="button button-soft"><?= e(t('View')) ?></button></form>
    <div class="table-scroll"><table class="daily-table">
      <thead><tr><th><?= e(t('Month')) ?></th><th><?= e(t('Worked')) ?></th><th><?= e(t('Target')) ?></th><th><?= e(t('Performance')) ?></th><th><?= e(t('Extra')) ?></th><th><?= e(t('Days recorded')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($year['months'] as $m): ?>
          <tr class="<?= $m['month'] > date('Y-m') ? 'muted-row' : '' ?>">
            <td><a href="/timesheet?month=<?= e($m['month']) ?>"><strong><?= e(monthName((int)substr($m['month'], 5))) ?></strong></a></td>
            <td><?= e(formatMinutes($m['actual_minutes'])) ?></td>
            <td><?= e(formatMinutes($m['target_minutes'])) ?></td>
            <td><?= $m['target_to_date_minutes'] > 0 ? e((string)$m['performance_percent']) . '%' : '—' ?></td>
            <td><?= e(formatMinutes($m['extra_minutes'])) ?></td>
            <td><?= $m['entry_count'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr><th><?= e(t('Year total')) ?></th><th><?= e(formatMinutes($year['actual_minutes'])) ?></th><th><?= e(formatMinutes($year['target_minutes'])) ?></th>
        <th><?= e((string)$year['performance_percent']) ?>%</th><th><?= e(formatMinutes($year['extra_minutes'])) ?></th><th><?= $year['entry_count'] ?></th></tr></tfoot>
    </table></div>
    <p class="admin-note"><?= e(t('Performance compares worked hours with the target that is already due (future days are not counted).')) ?></p>
  </section>

<?php else:
    $timesheet = TimesheetCalculator::month(db(), $userId, $monthKey); ?>
  <section class="stats-grid">
    <article class="stat-card stat-primary"><span class="stat-label"><?= e(t('Hours this month')) ?></span><strong><?= e(formatMinutes($timesheet['actual_minutes'])) ?></strong><span class="stat-hint"><?= e(t('On working days')) ?></span></article>
    <article class="stat-card"><span class="stat-label"><?= e(t('Monthly target')) ?></span><strong><?= e(formatMinutes($timesheet['target_minutes'])) ?></strong><span class="stat-hint"><?= e(t('{due} due so far', ['due' => formatMinutes($timesheet['target_to_date_minutes'])])) ?></span></article>
    <article class="stat-card"><span class="stat-label"><?= e(t('Performance')) ?></span><strong><?= e((string)$timesheet['performance_percent']) ?>%</strong><span class="stat-hint"><?= e(t('Actual against target due')) ?></span></article>
    <article class="stat-card"><span class="stat-label"><?= e(t('Extra hours')) ?></span><strong><?= e(formatMinutes($timesheet['extra_minutes'])) ?></strong><span class="stat-hint"><?= e(t('Worked on days without a target')) ?></span></article>
  </section>

  <div class="content-grid">
    <section class="card entry-card">
      <div class="section-title"><div><span class="eyebrow"><?= e(t('DAILY LOG')) ?></span><h2><?= e(isset($_GET['edit']) ? t('Edit entry') : t('Record your hours')) ?></h2></div><span class="icon-badge">＋</span></div>
      <?php require __DIR__ . '/partials/entry-form.php'; ?>
    </section>

    <section class="card history-card">
      <div class="section-title">
        <div><span class="eyebrow"><?= e(t('TIMESHEET')) ?></span><h2><?= e(t('Monthly entries')) ?></h2></div>
        <form method="get" class="inline-filter"><input type="month" name="month" value="<?= e($monthKey) ?>"><button class="button button-soft"><?= e(t('View')) ?></button></form>
      </div>
      <div class="table-scroll">
        <table class="daily-table">
          <thead><tr><th><?= e(t('Date')) ?></th><th><?= e(t('Arrival')) ?></th><th><?= e(t('Leaving')) ?></th><th><?= e(t('Worked')) ?></th><th><?= e(t('Target')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Location')) ?></th><th><?= e(t('Description')) ?></th><th></th></tr></thead>
          <tbody>
            <?php foreach ($timesheet['days'] as $day): ?>
              <tr class="<?= $day['is_non_working'] ? 'muted-row' : '' ?>">
                <td><strong><?= e(formatDay($day['work_date'])) ?></strong><small><?= e(weekdayShort($day['weekday'])) ?></small></td>
                <td><?= e($day['arrival_time'] ? substr($day['arrival_time'], 0, 5) : '—') ?></td>
                <td><?= e($day['leaving_time'] ? substr($day['leaving_time'], 0, 5) : '—') ?></td>
                <td><?= $day['worked_minutes'] === null ? '—' : e(formatMinutes($day['worked_minutes'])) ?><?= $day['extra_minutes'] > 0 ? ' <small>' . e(t('extra')) . '</small>' : '' ?></td>
                <td><?= $day['target_minutes'] > 0 ? e(formatMinutes($day['target_minutes'])) : '—' ?></td>
                <td><?= statusTag($day['status'], $day['is_non_working'] && !$day['is_future'] ? dayOffLabel($day) : ($day['holiday'] ?? null)) ?></td>
                <td><?= e($day['location'] ? t($day['location']) : '—') ?></td>
                <td class="description-cell"><?= e($day['description'] ?? '') ?><?= $day['event_title'] ? '<small>▦ ' . e($day['event_title']) . '</small>' : '' ?></td>
                <td><?php if (TimeEntryService::employeeCanEdit($day['work_date'])): ?><a class="button button-soft small-button" href="/timesheet?month=<?= e($monthKey) ?>&amp;edit=<?= e($day['work_date']) ?>#entry-form"><?= e($day['worked_minutes'] === null ? t('Add') : t('Edit')) ?></a><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr><th colspan="3"><?= e(t('Month total')) ?></th><th><?= e(formatMinutes($timesheet['actual_minutes'])) ?></th><th><?= e(formatMinutes($timesheet['target_minutes'])) ?></th><th><?= e((string)$timesheet['performance_percent']) ?>%</th><th colspan="3"><?= e(t('Extra')) ?> <?= e(formatMinutes($timesheet['extra_minutes'])) ?></th></tr></tfoot>
        </table>
      </div>
    </section>
  </div>
<?php endif; ?>
<?php renderAppEnd();
