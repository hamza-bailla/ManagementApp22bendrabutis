<?php
/** Team directory, invitations, edit, deactivate / reactivate. */
$types = appSettings()['employment_types'];
$rows = fetchAllRows("SELECT u.id, u.name, u.email, u.status, u.last_login_at, e.employment_type, e.notes,
        (SELECT s.daily_target_minutes FROM employee_schedules s WHERE s.user_id = u.id AND s.effective_from <= CURDATE()
           AND (s.effective_to IS NULL OR s.effective_to >= CURDATE()) ORDER BY s.effective_from DESC LIMIT 1) AS target_today,
        (SELECT MAX(i.expires_at) FROM invitations i WHERE i.user_id = u.id AND i.accepted_at IS NULL) AS invite_expires
    FROM users u LEFT JOIN employees e ON e.user_id = u.id
    WHERE u.role = 'employee' ORDER BY u.status = 'deactivated', u.name");
$editing = null;
foreach ($rows as $row) {
    if ((int)$row['id'] === (int)($_GET['edit'] ?? 0)) {
        $editing = $row;
    }
}
$statusLabels = ['pending' => t('Invitation pending'), 'active' => t('Active'), 'deactivated' => t('Deactivated')];
?>
<section class="admin-panel">
  <h2><?= e(t('Invite employee')) ?></h2>
  <form method="post" class="admin-form admin-form-grid" data-modal-title="<?= e(t('Invite employee')) ?>" data-modal-trigger="<?= e(t('Invite employee')) ?>">
    <?= csrfField() ?><input type="hidden" name="admin_action" value="invite">
    <label><?= e(t('Full name')) ?><input name="name" maxlength="160" required></label>
    <label><?= e(t('Work email')) ?><input type="email" name="email" maxlength="190" required></label>
    <label><?= e(t('Employment type')) ?><select name="employment_type">
      <?php foreach ($types as $value => $type): ?><option value="<?= e($value) ?>"><?= e(t($type['label'])) ?></option><?php endforeach; ?></select></label>
    <label><?= e(t('Start date')) ?><input type="date" name="effective_from" value="<?= e(date('Y-m-d')) ?>" required><small><?= e(t('Targets count from this date.')) ?></small></label>
    <button class="button button-primary"><?= e(t('Send invitation')) ?></button>
  </form>
  <p class="admin-note"><?= e(t('The employee receives an e-mail link valid for 72 hours and chooses their own password.')) ?></p>
</section>

<?php if ($editing): ?>
<section class="admin-panel">
  <form method="post" class="admin-form admin-form-grid" data-modal-title="<?= e(t('Edit employee')) ?>" data-modal-trigger="<?= e(t('Edit employee')) ?>" data-modal-open="1">
    <?= csrfField() ?><input type="hidden" name="admin_action" value="employee_update"><input type="hidden" name="user_id" value="<?= (int)$editing['id'] ?>">
    <label><?= e(t('Full name')) ?><input name="name" maxlength="160" value="<?= e($editing['name']) ?>" required></label>
    <label><?= e(t('Work email')) ?><input type="email" name="email" maxlength="190" value="<?= e($editing['email']) ?>" required></label>
    <label><?= e(t('Employment type')) ?><select name="employment_type">
      <?php foreach ($types as $value => $type): ?><option value="<?= e($value) ?>" <?= $editing['employment_type'] === $value ? 'selected' : '' ?>><?= e(t($type['label'])) ?></option><?php endforeach; ?></select></label>
    <label class="wide-label"><?= e(t('Notes')) ?><textarea name="notes" rows="3" maxlength="2000"><?= e($editing['notes'] ?? '') ?></textarea></label>
    <p class="wide-label admin-note"><?= e(t('To change the daily target or working days, add a schedule version under Schedules & targets. Past months keep their old target.')) ?> <a href="/admin?section=targets&amp;employee=<?= (int)$editing['id'] ?>"><?= e(t('Schedules & targets')) ?> →</a></p>
    <button class="button button-primary"><?= e(t('Save employee')) ?></button>
    <a class="button button-soft" href="/admin?section=employees"><?= e(t('Cancel')) ?></a>
  </form>
</section>
<?php endif; ?>

<section class="admin-panel">
  <h2><?= e(t('Team directory')) ?></h2>
  <?php if (!$rows): ?><div class="admin-empty"><?= e(t('No employees yet.')) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Name')) ?></th><th><?= e(t('Email')) ?></th><th><?= e(t('Type')) ?></th><th><?= e(t('Daily target today')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Last sign-in')) ?></th><th><?= e(t('Manage')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr class="<?= $row['status'] === 'deactivated' ? 'muted-row' : '' ?>">
        <td><?= e($row['name']) ?></td>
        <td><?= e($row['email']) ?></td>
        <td><?= e(t($types[$row['employment_type']]['label'] ?? '—')) ?></td>
        <td><?= $row['target_today'] !== null ? e(formatMinutes((int)$row['target_today'])) : '—' ?></td>
        <td><?= e($statusLabels[$row['status']]) ?><?php if ($row['status'] === 'pending'): ?><small class="muted"><?= $row['invite_expires'] && $row['invite_expires'] > date('Y-m-d H:i:s') ? e(t('link valid until {date}', ['date' => substr($row['invite_expires'], 0, 16)])) : e(t('link expired')) ?></small><?php endif; ?></td>
        <td><?= e($row['last_login_at'] ? substr($row['last_login_at'], 0, 16) : '—') ?></td>
        <td><div class="row-actions">
          <?= editLink('/admin?section=employees&edit=' . $row['id'], t('Edit employee')) ?>
          <?php if ($row['status'] === 'pending'): ?>
            <?= actionButton('employee_invite_again', ['user_id' => $row['id']], t('Resend invitation'), t('Send a new 72-hour setup link? Previous links will stop working.')) ?>
          <?php endif; ?>
          <?php if ($row['status'] === 'deactivated'): ?>
            <?= actionButton('employee_reactivate', ['user_id' => $row['id']], t('Reactivate')) ?>
          <?php else: ?>
            <?= actionButton('employee_deactivate', ['user_id' => $row['id']], t('Deactivate'), t('Deactivate this employee? They can no longer sign in; their history stays saved.'), 'button button-soft danger-button') ?>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
