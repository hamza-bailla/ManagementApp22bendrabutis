<?php
/** Events and workshops: create, edit, delete, responsible employees. */
$showPast = ($_GET['past'] ?? '') === '1';
$rows = fetchAllRows('SELECT e.id, e.title, e.category, e.event_date, e.start_time, e.end_time, e.place,
        GROUP_CONCAT(u.name ORDER BY u.name SEPARATOR ", ") AS responsible
    FROM events e LEFT JOIN event_assignments a ON a.event_id = e.id LEFT JOIN users u ON u.id = a.user_id
    WHERE ' . ($showPast ? 'e.event_date < CURDATE()' : 'e.event_date >= CURDATE()') . '
    GROUP BY e.id ORDER BY e.event_date ' . ($showPast ? 'DESC' : 'ASC') . ', e.start_time LIMIT 200');
$editing = isset($_GET['edit_event']) ? fetchRow('SELECT * FROM events WHERE id = ?', [(int)$_GET['edit_event']]) : null;
$editingAssignees = $editing ? array_map('intval', array_column(fetchAllRows('SELECT user_id FROM event_assignments WHERE event_id = ?', [$editing['id']]), 'user_id')) : [];
$employees = activeEmployees();
foreach (array_diff($editingAssignees, array_map('intval', array_column($employees, 'id'))) as $missingId) {
    $employees[] = fetchRow('SELECT id, name FROM users WHERE id = ?', [$missingId]);
}
?>
<section class="admin-panel">
  <h2><?= e($editing ? t('Edit event or workshop') : t('Create event or workshop')) ?></h2>
  <form method="post" class="admin-form admin-form-grid" data-modal-title="<?= e($editing ? t('Edit event or workshop') : t('Create event or workshop')) ?>" data-modal-trigger="<?= e(t('Create event')) ?>" <?= $editing ? 'data-modal-open="1"' : '' ?>>
    <?= csrfField() ?>
    <input type="hidden" name="admin_action" value="<?= $editing ? 'event_update' : 'event' ?>">
    <?php if ($editing): ?><input type="hidden" name="event_id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
    <label><?= e(t('Title')) ?><input name="title" maxlength="180" value="<?= e($editing['title'] ?? '') ?>" required></label>
    <label><?= e(t('Category')) ?><input name="category" maxlength="80" value="<?= e($editing['category'] ?? '') ?>" placeholder="<?= e(t('Workshop, meeting, camp…')) ?>"></label>
    <label><?= e(t('Date')) ?><input type="date" name="event_date" value="<?= e($editing['event_date'] ?? '') ?>" required></label>
    <label><?= e(t('Place')) ?><input name="place" maxlength="180" value="<?= e($editing['place'] ?? '') ?>"></label>
    <label><?= e(t('Start time')) ?><input type="time" name="start_time" value="<?= e(substr((string)($editing['start_time'] ?? ''), 0, 5)) ?>"></label>
    <label><?= e(t('End time')) ?><input type="time" name="end_time" value="<?= e(substr((string)($editing['end_time'] ?? ''), 0, 5)) ?>"></label>
    <label class="wide-label"><?= e(t('Description')) ?><textarea name="description" rows="2" maxlength="5000"><?= e($editing['description'] ?? '') ?></textarea></label>
    <fieldset class="wide-label"><legend><?= e(t('Responsible employees')) ?></legend>
      <?php foreach ($employees as $person): ?><label class="check-label"><input type="checkbox" name="assignees[]" value="<?= (int)$person['id'] ?>" <?= in_array((int)$person['id'], $editingAssignees, true) ? 'checked' : '' ?>><?= e($person['name']) ?></label><?php endforeach; ?>
    </fieldset>
    <button class="button button-primary"><?= e($editing ? t('Save event') : t('Create event')) ?></button>
    <?php if ($editing): ?><a class="button button-soft" href="/admin?section=events"><?= e(t('Cancel')) ?></a><?php endif; ?>
  </form>
</section>

<section class="admin-panel">
  <div class="panel-heading"><h2><?= e($showPast ? t('Past events') : t('Upcoming events')) ?></h2>
    <a class="button button-soft" href="/admin?section=events<?= $showPast ? '' : '&amp;past=1' ?>"><?= e($showPast ? t('Show upcoming') : t('Show past')) ?></a></div>
  <?php if (!$rows): ?><div class="admin-empty"><?= e(t('No events or workshops yet.')) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Title')) ?></th><th><?= e(t('Category')) ?></th><th><?= e(t('Date')) ?></th><th><?= e(t('Time')) ?></th><th><?= e(t('Place')) ?></th><th><?= e(t('Responsible')) ?></th><th><?= e(t('Manage')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $event): ?>
      <tr>
        <td><?= e($event['title']) ?></td><td><?= e($event['category'] ?? '—') ?></td><td><?= e(formatLongDate($event['event_date'])) ?></td>
        <td><?= e($event['start_time'] ? substr($event['start_time'], 0, 5) . ($event['end_time'] ? '–' . substr($event['end_time'], 0, 5) : '') : t('All day')) ?></td>
        <td><?= e($event['place'] ?? '—') ?></td><td><?= e($event['responsible'] ?? '—') ?></td>
        <td><div class="row-actions"><?= editLink('/admin?section=events&edit_event=' . $event['id'], t('Edit event')) ?>
          <?= actionButton('event_delete', ['event_id' => $event['id']], t('Delete event'), t('Delete this event or workshop? Linked time entries keep their hours.'), 'button button-soft danger-button', iconDelete()) ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
