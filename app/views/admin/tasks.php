<?php
/** Tasks: create/edit/delete, per-employee status, reopen; filters by employee, status and overdue. */
$employeeFilter = (int)($_GET['employee'] ?? 0);
$statusFilter = in_array($_GET['status'] ?? '', ['pending', 'done', 'overdue'], true) ? $_GET['status'] : '';
$today = date('Y-m-d');

$where = ['1 = 1'];
$params = [];
if ($employeeFilter > 0) {
    $where[] = 'a.user_id = ?';
    $params[] = $employeeFilter;
}
if ($statusFilter === 'pending' || $statusFilter === 'done') {
    $where[] = 'a.status = ?';
    $params[] = $statusFilter;
} elseif ($statusFilter === 'overdue') {
    $where[] = "a.status = 'pending' AND t.due_date < ?";
    $params[] = $today;
}
$rows = fetchAllRows('SELECT t.id AS task_id, t.title, t.description, t.due_date, t.priority, a.id AS assignment_id, a.status, a.completed_at, a.note, u.name
    FROM tasks t JOIN task_assignments a ON a.task_id = t.id JOIN users u ON u.id = a.user_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY t.due_date IS NULL, t.due_date, t.id, u.name', $params);
$tasks = [];
foreach ($rows as $row) {
    $tasks[$row['task_id']] ??= $row + ['assignments' => []];
    $tasks[$row['task_id']]['assignments'][] = $row;
}

$editing = isset($_GET['edit_task']) ? fetchRow('SELECT * FROM tasks WHERE id = ?', [(int)$_GET['edit_task']]) : null;
$editingAssignees = $editing ? array_map('intval', array_column(fetchAllRows('SELECT user_id FROM task_assignments WHERE task_id = ?', [$editing['id']]), 'user_id')) : [];
$employees = activeEmployees();
// Keep already-assigned people in the list even if they were deactivated meanwhile.
foreach (array_diff($editingAssignees, array_map('intval', array_column($employees, 'id'))) as $missingId) {
    $employees[] = fetchRow('SELECT id, name FROM users WHERE id = ?', [$missingId]);
}
$priorities = appSettings()['task_priorities'];
?>
<section class="admin-panel">
  <h2><?= e($editing ? t('Edit task') : t('Create and assign task')) ?></h2>
  <form method="post" class="admin-form admin-form-grid" data-modal-title="<?= e($editing ? t('Edit task') : t('Create and assign task')) ?>" data-modal-trigger="<?= e(t('Create task')) ?>" <?= $editing ? 'data-modal-open="1"' : '' ?>>
    <?= csrfField() ?>
    <input type="hidden" name="admin_action" value="<?= $editing ? 'task_update' : 'task' ?>">
    <?php if ($editing): ?><input type="hidden" name="task_id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
    <label><?= e(t('Title')) ?><input name="title" maxlength="180" value="<?= e($editing['title'] ?? '') ?>" required></label>
    <label><?= e(t('Due date')) ?><input type="date" name="due_date" value="<?= e($editing['due_date'] ?? '') ?>"></label>
    <label><?= e(t('Priority')) ?><select name="priority"><?php foreach ($priorities as $value => $label): ?><option value="<?= e($value) ?>" <?= ($editing['priority'] ?? 'normal') === $value ? 'selected' : '' ?>><?= e(t($label)) ?></option><?php endforeach; ?></select></label>
    <label class="wide-label"><?= e(t('Description')) ?><textarea name="description" rows="3" maxlength="5000"><?= e($editing['description'] ?? '') ?></textarea></label>
    <fieldset class="wide-label"><legend><?= e(t('Assign employees')) ?></legend>
      <?php foreach ($employees as $person): ?><label class="check-label"><input type="checkbox" name="assignees[]" value="<?= (int)$person['id'] ?>" <?= in_array((int)$person['id'], $editingAssignees, true) ? 'checked' : '' ?>><?= e($person['name']) ?></label><?php endforeach; ?>
    </fieldset>
    <?php if ($editing): ?><p class="wide-label admin-note"><?= e(t('Unticking an employee removes their assignment. Statuses of the others are kept.')) ?></p><?php endif; ?>
    <button class="button button-primary"><?= e($editing ? t('Save task') : t('Create task')) ?></button>
    <?php if ($editing): ?><a class="button button-soft" href="/admin?section=tasks"><?= e(t('Cancel')) ?></a><?php endif; ?>
  </form>
</section>

<section class="admin-panel">
  <div class="panel-heading"><h2><?= e(t('Team tasks')) ?></h2>
    <form method="get" class="inline-filter"><input type="hidden" name="section" value="tasks">
      <select name="employee"><option value="0"><?= e(t('All employees')) ?></option><?php foreach (historyEmployees() as $person): ?><option value="<?= (int)$person['id'] ?>" <?= (int)$person['id'] === $employeeFilter ? 'selected' : '' ?>><?= e($person['name']) ?></option><?php endforeach; ?></select>
      <select name="status"><option value=""><?= e(t('All statuses')) ?></option><?php foreach (['pending' => t('Pending'), 'done' => t('Done'), 'overdue' => t('Overdue')] as $value => $label): ?><option value="<?= $value ?>" <?= $statusFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
      <button class="button button-soft"><?= e(t('Filter')) ?></button></form></div>
  <?php if (!$tasks): ?><div class="admin-empty"><?= e(t('No tasks match these filters.')) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Task')) ?></th><th><?= e(t('Due date')) ?></th><th><?= e(t('Priority')) ?></th><th><?= e(t('Assigned to')) ?></th><th><?= e(t('Manage')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($tasks as $task): ?>
      <tr>
        <td><strong><?= e($task['title']) ?></strong><?php if ($task['description']): ?><small class="muted"><?= e(mb_strimwidth($task['description'], 0, 120, '…')) ?></small><?php endif; ?></td>
        <td class="<?= $task['due_date'] && $task['due_date'] < $today ? 'text-danger' : '' ?>"><?= e($task['due_date'] ?? '—') ?></td>
        <td><?= e(t($priorities[$task['priority']])) ?></td>
        <td><?php foreach ($task['assignments'] as $a): $overdue = $a['status'] === 'pending' && $task['due_date'] && $task['due_date'] < $today; ?>
          <div class="assignment-line">
            <span class="status-tag <?= $a['status'] === 'done' ? 'good' : ($overdue ? 'low' : 'mid') ?>"><?= e($a['status'] === 'done' ? t('Done') : ($overdue ? t('Overdue') : t('Pending'))) ?></span>
            <?= e($a['name']) ?><?= $a['completed_at'] ? ' <small>' . e(substr($a['completed_at'], 0, 16)) . '</small>' : '' ?><?= $a['note'] ? ' <small>“' . e($a['note']) . '”</small>' : '' ?>
            <?php if ($a['status'] === 'done'): ?><?= actionButton('assignment_reopen', ['assignment_id' => $a['assignment_id']], t('Reopen'), '', 'button button-soft small-button') ?><?php endif; ?>
          </div>
        <?php endforeach; ?></td>
        <td><div class="row-actions"><?= editLink('/admin?section=tasks&edit_task=' . $task['task_id'], t('Edit task')) ?>
          <?= actionButton('task_delete', ['task_id' => $task['task_id']], t('Delete task'), t('Delete this task for everyone?'), 'button button-soft danger-button', iconDelete()) ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
