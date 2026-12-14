<?php
/** Working hours and corrections. Every admin change is stored in the activity log. */
$monthKey = isValidMonth((string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : date('Y-m');
$employeeFilter = (int)($_GET['employee'] ?? 0);
$from = isValidDate((string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : $monthKey . '-01';
$to = isValidDate((string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : date('Y-m-t', strtotime($monthKey . '-01'));
if ($to < $from) {
    [$from, $to] = [$to, $from];
}
$employees = historyEmployees();
$returnTo = '/admin?' . http_build_query(['section' => 'hours', 'month' => $monthKey, 'employee' => $employeeFilter ?: null]);

// Correction form: edit an existing entry (?edit_entry=ID) or add one (?add_for=USER&date=Y-m-d).
$editEntry = isset($_GET['edit_entry']) ? fetchRow('SELECT * FROM time_entries WHERE id = ?', [(int)$_GET['edit_entry']]) : null;
$addDate = isValidDate((string)($_GET['date'] ?? '')) ? (string)$_GET['date'] : date('Y-m-d');
$formUser = $editEntry ? (int)$editEntry['user_id'] : (int)($_GET['add_for'] ?? $employeeFilter);
$formValues = $editEntry ?? ['work_date' => $addDate, 'arrival_time' => '', 'leaving_time' => '', 'location_id' => 0, 'description' => '', 'event_id' => null];
if ($error && ($_POST['admin_action'] ?? '') === 'time_entry_save') {
    $formValues = array_merge($formValues, array_intersect_key($_POST, $formValues));
    $formUser = (int)($_POST['user_id'] ?? $formUser);
}
$formDate = (string)$formValues['work_date'];
$entryForm = [
    'values' => $formValues,
    'locations' => fetchAllRows('SELECT id, name, active FROM work_locations ORDER BY active DESC, name'),
    'events' => fetchAllRows('SELECT id, title, event_date FROM events WHERE event_date BETWEEN ? AND ? ORDER BY event_date DESC', [date('Y-m-d', strtotime($formDate . ' -31 days')), $formDate]),
    'min_date' => null,
    'admin' => true,
    'employees' => $employees,
    'user_id' => $formUser,
    'return_to' => $returnTo,
];
$openForm = $editEntry !== null || isset($_GET['add_for']) || ($error && ($_POST['admin_action'] ?? '') === 'time_entry_save');
?>
<section class="admin-panel">
  <form method="get" class="inline-filter filter-wrap">
    <input type="hidden" name="section" value="hours">
    <label><?= e(t('Employee')) ?><select name="employee"><option value="0"><?= e(t('All employees')) ?></option>
      <?php foreach ($employees as $person): ?><option value="<?= (int)$person['id'] ?>" <?= (int)$person['id'] === $employeeFilter ? 'selected' : '' ?>><?= e($person['name']) ?><?= $person['status'] === 'deactivated' ? ' (' . e(t('deactivated')) . ')' : '' ?></option><?php endforeach; ?></select></label>
    <label><?= e(t('Month')) ?><input type="month" name="month" value="<?= e($monthKey) ?>"></label>
    <?php if (!$employeeFilter): ?>
      <label><?= e(t('From')) ?><input type="date" name="from" value="<?= e((string)($_GET['from'] ?? '')) ?>"></label>
      <label><?= e(t('To')) ?><input type="date" name="to" value="<?= e((string)($_GET['to'] ?? '')) ?>"></label>
    <?php endif; ?>
    <button class="button button-soft"><?= e(t('Filter')) ?></button>
  </form>
</section>

<section class="admin-panel">
  <h2><?= e($editEntry ? t('Correct time entry') : t('Add time entry')) ?></h2>
  <div data-modal-title="<?= e($editEntry ? t('Correct time entry') : t('Add time entry')) ?>" data-modal-trigger="<?= e(t('Add time entry')) ?>" <?= $openForm ? 'data-modal-open="1"' : '' ?> class="modal-source">
    <?php require dirname(__DIR__) . '/partials/entry-form.php'; ?>
  </div>
</section>

<?php if ($employeeFilter > 0):
    $timesheet = TimesheetCalculator::month(db(), $employeeFilter, $monthKey); ?>
<section class="admin-panel">
  <div class="panel-heading"><div><h2><?= e(t('Timesheet')) ?> · <?= e(formatMonth($monthKey)) ?></h2>
    <p class="muted"><?= e(t('Worked {actual} of {target} due · {percent}% · extra {extra}', ['actual' => formatMinutes($timesheet['actual_minutes']), 'target' => formatMinutes($timesheet['target_to_date_minutes']), 'percent' => $timesheet['performance_percent'], 'extra' => formatMinutes($timesheet['extra_minutes'])])) ?></p></div>
    <div class="quick-links"><a href="/admin/export?type=timesheet&amp;format=xlsx&amp;month=<?= e($monthKey) ?>&amp;employee=<?= $employeeFilter ?>">Excel</a><a href="/admin/export?type=timesheet&amp;format=csv&amp;month=<?= e($monthKey) ?>&amp;employee=<?= $employeeFilter ?>">CSV</a></div></div>
  <div class="table-scroll"><table class="daily-table">
    <thead><tr><th><?= e(t('Date')) ?></th><th><?= e(t('Arrival')) ?></th><th><?= e(t('Leaving')) ?></th><th><?= e(t('Worked')) ?></th><th><?= e(t('Target')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Location')) ?></th><th><?= e(t('Description')) ?></th><th><?= e(t('Manage')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($timesheet['days'] as $day): ?>
      <tr class="<?= $day['is_non_working'] ? 'muted-row' : '' ?>">
        <td><strong><?= e(formatDay($day['work_date'])) ?></strong><small><?= e(weekdayShort($day['weekday'])) ?></small></td>
        <td><?= e($day['arrival_time'] ? substr($day['arrival_time'], 0, 5) : '—') ?></td>
        <td><?= e($day['leaving_time'] ? substr($day['leaving_time'], 0, 5) : '—') ?></td>
        <td><?= $day['worked_minutes'] === null ? '—' : e(formatMinutes($day['worked_minutes'])) ?></td>
        <td><?= $day['target_minutes'] > 0 ? e(formatMinutes($day['target_minutes'])) : '—' ?></td>
        <td><?= statusTag($day['status'], $day['is_non_working'] && !$day['is_future'] ? dayOffLabel($day) : null) ?></td>
        <td><?= e($day['location'] ? t($day['location']) : '—') ?></td>
        <td class="description-cell"><?= e($day['description'] ?? '') ?><?= $day['event_title'] ? '<small>▦ ' . e($day['event_title']) . '</small>' : '' ?></td>
        <td><div class="row-actions"><?php if ($day['entry_id']): ?>
          <?= editLink($returnTo . '&edit_entry=' . $day['entry_id'], t('Correct entry')) ?>
          <?= actionButton('time_entry_delete', ['entry_id' => $day['entry_id'], 'return_to' => $returnTo], t('Delete entry'), t('Delete this time entry?'), 'button button-soft danger-button', iconDelete()) ?>
        <?php elseif (!$day['is_future']): ?>
          <a class="button button-soft small-button" href="<?= e($returnTo . '&add_for=' . $employeeFilter . '&date=' . $day['work_date']) ?>"><?= e(t('Add')) ?></a>
        <?php endif; ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="3"><?= e(t('Month total')) ?></th><th><?= e(formatMinutes($timesheet['actual_minutes'])) ?></th><th><?= e(formatMinutes($timesheet['target_minutes'])) ?></th><th><?= e((string)$timesheet['performance_percent']) ?>%</th><th colspan="3"><?= e(t('Extra')) ?> <?= e(formatMinutes($timesheet['extra_minutes'])) ?></th></tr></tfoot>
  </table></div>
</section>

<?php else:
    $rows = fetchAllRows('SELECT t.id, u.name, t.work_date, t.arrival_time, t.leaving_time, t.worked_minutes, l.name AS location, t.description,
            t.last_edited_at, editor.name AS editor
        FROM time_entries t JOIN users u ON u.id = t.user_id JOIN work_locations l ON l.id = t.location_id
        LEFT JOIN users editor ON editor.id = t.last_edited_by
        WHERE t.work_date BETWEEN ? AND ? ORDER BY t.work_date DESC, u.name', [$from, $to]); ?>
<section class="admin-panel">
  <h2><?= e(t('Entries {from} – {to}', ['from' => $from, 'to' => $to])) ?></h2>
  <p class="admin-note"><?= e(t('Choose an employee to see every day of the month, including days that are not registered.')) ?></p>
  <?php if (!$rows): ?><div class="admin-empty"><?= e(t('No records to show yet.')) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Employee')) ?></th><th><?= e(t('Date')) ?></th><th><?= e(t('Arrival')) ?></th><th><?= e(t('Leaving')) ?></th><th><?= e(t('Worked')) ?></th><th><?= e(t('Location')) ?></th><th><?= e(t('Last edited')) ?></th><th><?= e(t('Manage')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr>
        <td><?= e($row['name']) ?></td><td><?= e($row['work_date']) ?></td>
        <td><?= e(substr($row['arrival_time'], 0, 5)) ?></td><td><?= e(substr($row['leaving_time'], 0, 5)) ?></td>
        <td><?= e(formatMinutes((int)$row['worked_minutes'])) ?></td><td><?= e(t($row['location'])) ?></td>
        <td><?= $row['last_edited_at'] ? e(substr($row['last_edited_at'], 0, 16) . ($row['editor'] ? ' · ' . $row['editor'] : '')) : '—' ?></td>
        <td><div class="row-actions">
          <?= editLink($returnTo . '&edit_entry=' . $row['id'], t('Correct entry')) ?>
          <?= actionButton('time_entry_delete', ['entry_id' => $row['id'], 'return_to' => $returnTo], t('Delete entry'), t('Delete this time entry?'), 'button button-soft danger-button', iconDelete()) ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php endif;
