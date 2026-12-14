<?php
/** Monthly report for the whole team or one employee, with Excel and CSV exports. */
$monthKey = isValidMonth((string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : date('Y-m');
$employeeFilter = (int)($_GET['employee'] ?? 0);
$employees = historyEmployees();

require_once dirname(__DIR__) . '/export-data.php';
$report = teamReport($monthKey, $employeeFilter);
$query = 'month=' . urlencode($monthKey) . ($employeeFilter ? '&employee=' . $employeeFilter : '');
$chartMax = 1;
foreach ($report['rows'] as $row) {
    $chartMax = max($chartMax, $row['month']['actual_minutes'] + $row['month']['extra_minutes'], $row['month']['target_minutes']);
}
?>
<section class="admin-panel">
  <div class="panel-heading">
    <h2><?= e(t('Monthly report')) ?> · <?= e(formatMonth($monthKey)) ?></h2>
    <form method="get" class="inline-filter filter-wrap"><input type="hidden" name="section" value="reports">
      <label><?= e(t('Month')) ?><input type="month" name="month" value="<?= e($monthKey) ?>"></label>
      <label><?= e(t('Employee')) ?><select name="employee"><option value="0"><?= e(t('Whole team')) ?></option>
        <?php foreach ($employees as $person): ?><option value="<?= (int)$person['id'] ?>" <?= (int)$person['id'] === $employeeFilter ? 'selected' : '' ?>><?= e($person['name']) ?></option><?php endforeach; ?></select></label>
      <button class="button button-soft"><?= e(t('Show report')) ?></button></form>
  </div>
  <div class="quick-links">
    <a href="/admin/export?type=report&amp;format=xlsx&amp;<?= e($query) ?>"><?= e(t('Report')) ?> · Excel</a>
    <a href="/admin/export?type=report&amp;format=csv&amp;<?= e($query) ?>"><?= e(t('Report')) ?> · CSV</a>
    <?php if ($employeeFilter): ?>
      <a href="/admin/export?type=timesheet&amp;format=xlsx&amp;<?= e($query) ?>"><?= e(t('Monthly timesheet')) ?> · Excel</a>
      <a href="/admin/export?type=timesheet&amp;format=csv&amp;<?= e($query) ?>"><?= e(t('Monthly timesheet')) ?> · CSV</a>
    <?php endif; ?>
  </div>

  <?php if (!$report['rows']): ?><div class="admin-empty"><?= e(t('No records to show yet.')) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Employee')) ?></th><th><?= e(t('Days recorded')) ?></th><th><?= e(t('Target (month)')) ?></th><th><?= e(t('Target due')) ?></th><th><?= e(t('Actual')) ?></th><th><?= e(t('Performance')) ?></th><th><?= e(t('Extra')) ?></th>
      <?php foreach (array_keys(appSettings()['status']['labels']) as $status): ?><th><?= e(statusLabel($status)) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($report['rows'] as $row): $m = $row['month']; ?>
      <tr><td><a href="/admin?section=hours&amp;employee=<?= (int)$row['id'] ?>&amp;month=<?= e($monthKey) ?>"><?= e($row['name']) ?></a></td>
        <td><?= $m['entry_count'] ?></td><td><?= e(formatMinutes($m['target_minutes'])) ?></td><td><?= e(formatMinutes($m['target_to_date_minutes'])) ?></td>
        <td><?= e(formatMinutes($m['actual_minutes'])) ?></td><td><?= e((string)$m['performance_percent']) ?>%</td><td><?= e(formatMinutes($m['extra_minutes'])) ?></td>
        <?php foreach ($m['status_counts'] as $count): ?><td><?= $count ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
    <?php $total = $report['total']; ?>
    <tfoot><tr><th><?= e(t('Team total')) ?></th><th><?= $total['entry_count'] ?></th><th><?= e(formatMinutes($total['target_minutes'])) ?></th><th><?= e(formatMinutes($total['target_to_date_minutes'])) ?></th>
      <th><?= e(formatMinutes($total['actual_minutes'])) ?></th><th><?= e((string)$total['performance_percent']) ?>%</th><th><?= e(formatMinutes($total['extra_minutes'])) ?></th>
      <?php foreach ($total['status_counts'] as $count): ?><th><?= $count ?></th><?php endforeach; ?></tr></tfoot>
  </table></div>

  <h3 class="subheading"><?= e(t('Employee comparison')) ?></h3>
  <div class="comparison-chart">
    <?php foreach ($report['rows'] as $row): $m = $row['month']; ?>
      <div class="comparison-row">
        <span class="comparison-name"><?= e($row['name']) ?></span>
        <span class="comparison-bars">
          <i class="bar-target" style="width:<?= round($m['target_minutes'] * 100 / $chartMax, 1) ?>%"></i>
          <i class="bar-actual" style="width:<?= round($m['actual_minutes'] * 100 / $chartMax, 1) ?>%"></i>
          <i class="bar-extra" style="width:<?= round($m['extra_minutes'] * 100 / $chartMax, 1) ?>%"></i>
        </span>
        <span class="comparison-value"><?= e(formatMinutes($m['actual_minutes'])) ?> / <?= e(formatMinutes($m['target_minutes'])) ?></span>
      </div>
    <?php endforeach; ?>
    <div class="chart-legend"><span><i class="legend-target"></i><?= e(t('Target (month)')) ?></span><span><i class="legend-actual"></i><?= e(t('Actual')) ?></span><span><i class="legend-extra"></i><?= e(t('Extra')) ?></span></div>
  </div>
  <?php endif; ?>
  <p class="admin-note"><?= e(t('Actual = hours on days with a target. Extra = hours on weekends, holidays or full-day absences. Performance = actual ÷ target due so far.')) ?></p>
</section>
