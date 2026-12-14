<?php
/** Absences: annual leave, sick leave, other approved absence; full or partial days. */
$employeeFilter = (int)($_GET['employee'] ?? 0);
$year = (int)($_GET['year'] ?? date('Y'));
$params = [$year . '-12-31', $year . '-01-01'];
$sql = 'SELECT a.id, u.name, a.type, a.start_date, a.end_date, a.minutes_per_day, a.note, c.name AS created_by_name
    FROM absences a JOIN users u ON u.id = a.user_id JOIN users c ON c.id = a.created_by
    WHERE a.start_date <= ? AND a.end_date >= ?';
if ($employeeFilter > 0) {
    $sql .= ' AND a.user_id = ?';
    $params[] = $employeeFilter;
}
$rows = fetchAllRows($sql . ' ORDER BY a.start_date DESC', $params);
$types = appSettings()['absence_types'];
$employees = activeEmployees();
?>
<section class="admin-panel">
  <h2><?= e(t('Register an absence')) ?></h2>
  <form method="post" class="admin-form admin-form-grid" data-modal-title="<?= e(t('Register an absence')) ?>" data-modal-trigger="<?= e(t('Add absence')) ?>">
    <?= csrfField() ?><input type="hidden" name="admin_action" value="absence">
    <label><?= e(t('Employee')) ?><select name="user_id" required><option value=""><?= e(t('Select employee')) ?></option>
      <?php foreach ($employees as $person): ?><option value="<?= (int)$person['id'] ?>"><?= e($person['name']) ?></option><?php endforeach; ?></select></label>
    <label><?= e(t('Type')) ?><select name="type"><?php foreach ($types as $value => $label): ?><option value="<?= e($value) ?>"><?= e(t($label)) ?></option><?php endforeach; ?></select></label>
    <label><?= e(t('From')) ?><input type="date" name="start_date" required></label>
    <label><?= e(t('To')) ?><input type="date" name="end_date" required></label>
    <label><?= e(t('Minutes per day')) ?><input type="number" min="1" max="1440" name="minutes_per_day"><small><?= e(t('Leave blank for a full day. Example: 240 = 4 h off; the daily target is reduced by this amount.')) ?></small></label>
    <label><?= e(t('Note')) ?><input type="text" name="note" maxlength="500"></label>
    <button class="button button-primary"><?= e(t('Add absence')) ?></button>
  </form>
</section>

<section class="admin-panel">
  <div class="panel-heading"><h2><?= e(t('Approved time off')) ?></h2>
    <form method="get" class="inline-filter"><input type="hidden" name="section" value="absences">
      <select name="employee"><option value="0"><?= e(t('All employees')) ?></option><?php foreach (historyEmployees() as $person): ?><option value="<?= (int)$person['id'] ?>" <?= (int)$person['id'] === $employeeFilter ? 'selected' : '' ?>><?= e($person['name']) ?></option><?php endforeach; ?></select>
      <input type="number" name="year" min="2000" max="2100" value="<?= $year ?>">
      <button class="button button-soft"><?= e(t('Filter')) ?></button></form></div>
  <?php if (!$rows): ?><div class="admin-empty"><?= e(t('No absence records to show.')) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Employee')) ?></th><th><?= e(t('Type')) ?></th><th><?= e(t('From')) ?></th><th><?= e(t('To')) ?></th><th><?= e(t('Time off per day')) ?></th><th><?= e(t('Note')) ?></th><th><?= e(t('Registered by')) ?></th><th><?= e(t('Manage')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr>
        <td><?= e($row['name']) ?></td><td><?= e(t($types[$row['type']] ?? $row['type'])) ?></td>
        <td><?= e($row['start_date']) ?></td><td><?= e($row['end_date']) ?></td>
        <td><?= $row['minutes_per_day'] === null ? e(t('Full day')) : e(formatMinutes((int)$row['minutes_per_day'])) ?></td>
        <td><?= e($row['note'] ?? '—') ?></td><td><?= e($row['created_by_name']) ?></td>
        <td><?= actionButton('absence_delete', ['absence_id' => $row['id']], t('Revoke'), t('Revoke this absence record?'), 'button button-soft danger-button') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
