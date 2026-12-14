<?php
/** Schedule versions: daily target + working weekdays, each valid from a date. */
$employeeFilter = (int)($_GET['employee'] ?? 0);
$params = [];
$sql = "SELECT s.id, s.user_id, u.name, s.daily_target_minutes, s.working_days, s.effective_from, s.effective_to
    FROM employee_schedules s JOIN users u ON u.id = s.user_id WHERE u.status <> 'deactivated'";
if ($employeeFilter > 0) {
    $sql .= ' AND u.id = ?';
    $params[] = $employeeFilter;
}
$rows = fetchAllRows($sql . ' ORDER BY u.name, s.effective_from DESC', $params);
$countPerUser = array_count_values(array_column($rows, 'user_id'));
$employees = activeEmployees();
?>
<section class="admin-panel">
  <h2><?= e(t('Add schedule version')) ?></h2>
  <form method="post" class="admin-form admin-form-grid" data-modal-title="<?= e(t('Add schedule version')) ?>" data-modal-trigger="<?= e(t('Change target or working days')) ?>">
    <?= csrfField() ?><input type="hidden" name="admin_action" value="schedule">
    <label><?= e(t('Employee')) ?><select name="user_id" required><option value=""><?= e(t('Select employee')) ?></option>
      <?php foreach ($employees as $person): ?><option value="<?= (int)$person['id'] ?>" <?= (int)$person['id'] === $employeeFilter ? 'selected' : '' ?>><?= e($person['name']) ?></option><?php endforeach; ?></select></label>
    <label><?= e(t('Daily target (minutes)')) ?><input type="number" min="1" max="1440" name="daily_target_minutes" value="480" required><small><?= e(t('480 = 8 h, 240 = 4 h, 120 = 2 h')) ?></small></label>
    <label><?= e(t('Effective from')) ?><input type="date" name="effective_from" value="<?= e(date('Y-m-01', strtotime('+1 month'))) ?>" required><small><?= e(t('Earlier dates keep the previous target.')) ?></small></label>
    <fieldset class="wide-label"><legend><?= e(t('Working days')) ?></legend>
      <?php for ($d = 1; $d <= 7; $d++): ?><label class="check-label"><input type="checkbox" name="working_days[]" value="<?= $d ?>" <?= $d <= 5 ? 'checked' : '' ?>><?= e(weekdayShort($d)) ?></label><?php endfor; ?>
    </fieldset>
    <button class="button button-primary"><?= e(t('Save schedule')) ?></button>
  </form>
</section>

<section class="admin-panel">
  <div class="panel-heading"><h2><?= e(t('Versioned work schedules')) ?></h2>
    <form method="get" class="inline-filter"><input type="hidden" name="section" value="targets">
      <select name="employee"><option value="0"><?= e(t('All employees')) ?></option><?php foreach ($employees as $person): ?><option value="<?= (int)$person['id'] ?>" <?= (int)$person['id'] === $employeeFilter ? 'selected' : '' ?>><?= e($person['name']) ?></option><?php endforeach; ?></select>
      <button class="button button-soft"><?= e(t('Filter')) ?></button></form></div>
  <?php if (!$rows): ?><div class="admin-empty"><?= e(t('No records to show yet.')) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Employee')) ?></th><th><?= e(t('Daily target')) ?></th><th><?= e(t('Working days')) ?></th><th><?= e(t('Effective from')) ?></th><th><?= e(t('Effective to')) ?></th><th><?= e(t('Manage')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): $days = json_decode((string)$row['working_days'], true) ?: []; $current = $row['effective_from'] <= date('Y-m-d') && ($row['effective_to'] === null || $row['effective_to'] >= date('Y-m-d')); ?>
      <tr>
        <td><?= e($row['name']) ?><?= $current ? ' <span class="status-tag good">' . e(t('current')) . '</span>' : '' ?></td>
        <td><?= e(formatMinutes((int)$row['daily_target_minutes'])) ?></td>
        <td><?= e(implode(', ', array_map(static fn($d) => weekdayShort((int)$d), $days))) ?></td>
        <td><?= e($row['effective_from']) ?></td>
        <td><?= e($row['effective_to'] ?? t('open')) ?></td>
        <td><?php if ($countPerUser[$row['user_id']] > 1): ?><?= actionButton('schedule_delete', ['schedule_id' => $row['id']], t('Delete version'), t('Delete this schedule version? The previous version will cover its dates.'), 'button button-soft danger-button', iconDelete()) ?><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
