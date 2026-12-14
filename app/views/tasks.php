<?php
/** Employee task list: only the signed-in employee's own assignments. */
$notice = takeFlash();
$tasks = fetchAllRows("SELECT a.id AS assignment_id, a.status, a.completed_at, a.note, t.title, t.description, t.due_date, t.priority
    FROM task_assignments a JOIN tasks t ON t.id = a.task_id
    WHERE a.user_id = ? ORDER BY a.status = 'done', t.due_date IS NULL, t.due_date", [$user['id']]);
$today = date('Y-m-d');

renderAppStart($user, t('My tasks'), 'tasks');
?>
<div class="admin-page-heading"><div><span class="eyebrow"><?= e(t('STAFF WORKSPACE')) ?></span><h1><?= e(t('My tasks')) ?></h1><p><?= e(t('Your assigned work and due dates.')) ?></p></div></div>
<?php renderAlerts($error, $notice); ?>
<div class="staff-card-grid">
  <?php if (!$tasks): ?><section class="admin-panel empty-staff"><?= e(t('No tasks assigned to you yet.')) ?></section><?php endif; ?>
  <?php foreach ($tasks as $task): $overdue = $task['status'] === 'pending' && $task['due_date'] !== null && $task['due_date'] < $today; ?>
    <article class="staff-record <?= $task['status'] === 'done' ? 'record-done' : '' ?>">
      <div class="record-top">
        <span class="tag <?= $task['priority'] === 'high' ? 'tag-high' : 'tag-gray' ?>"><?= e(t('{priority} priority', ['priority' => t(appSettings()['task_priorities'][$task['priority']])])) ?></span>
        <span class="task-status"><?= e($task['status'] === 'done' ? t('Done') : ($overdue ? t('Overdue') : t('Pending'))) ?></span>
      </div>
      <h2><?= e($task['title']) ?></h2>
      <?php if ($task['description']): ?><p><?= nl2br(e($task['description'])) ?></p><?php endif; ?>
      <div class="record-meta <?= $overdue ? 'text-danger' : '' ?>"><?= e($task['due_date'] ? t('Due {date}', ['date' => formatLongDate($task['due_date'])]) : t('No due date')) ?></div>
      <?php if ($task['status'] === 'pending'): ?>
        <form method="post" action="/tasks" class="task-done-form">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="complete_task">
          <input type="hidden" name="assignment_id" value="<?= (int)$task['assignment_id'] ?>">
          <label><?= e(t('Note')) ?> <span class="muted">(<?= e(t('optional')) ?>)</span><input name="note" maxlength="500"></label>
          <button class="button button-primary"><?= e(t('Mark done')) ?></button>
        </form>
      <?php else: ?>
        <div class="done-note"><?= e(t('Completed {date}', ['date' => formatLongDate((string)$task['completed_at']) . ' ' . substr((string)$task['completed_at'], 11, 5)])) ?><?= $task['note'] ? ' · ' . e($task['note']) : '' ?></div>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
</div>
<?php renderAppEnd();
