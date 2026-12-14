<?php
/** Work locations shown in the entry form. Used locations are deactivated, not deleted, to keep history. */
$rows = fetchAllRows('SELECT l.id, l.name, l.active, (SELECT COUNT(*) FROM time_entries t WHERE t.location_id = l.id) AS used FROM work_locations l ORDER BY l.active DESC, l.name');
$editing = isset($_GET['edit_location']) ? fetchRow('SELECT id, name FROM work_locations WHERE id = ?', [(int)$_GET['edit_location']]) : null;
?>
<section class="admin-panel">
  <h2><?= e($editing ? t('Edit work location') : t('Add work location')) ?></h2>
  <form method="post" class="admin-form" data-modal-title="<?= e($editing ? t('Edit work location') : t('Add work location')) ?>" data-modal-trigger="<?= e(t('Add location')) ?>" <?= $editing ? 'data-modal-open="1"' : '' ?>>
    <?= csrfField() ?>
    <input type="hidden" name="admin_action" value="<?= $editing ? 'location_update' : 'location' ?>">
    <?php if ($editing): ?><input type="hidden" name="location_id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
    <label><?= e(t('Location name')) ?><input name="name" maxlength="100" value="<?= e($editing['name'] ?? '') ?>" required></label>
    <button class="button button-primary"><?= e($editing ? t('Save location') : t('Add location')) ?></button>
    <?php if ($editing): ?><a class="button button-soft" href="/admin?section=locations"><?= e(t('Cancel')) ?></a><?php endif; ?>
  </form>
</section>

<section class="admin-panel">
  <h2><?= e(t('Available locations')) ?></h2>
  <?php if (!$rows): ?><div class="admin-empty"><?= e(t('No work locations yet.')) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Location')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Used in entries')) ?></th><th><?= e(t('Manage')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr class="<?= (int)$row['active'] ? '' : 'muted-row' ?>">
        <td><?= e(t($row['name'])) ?></td>
        <td><?= e((int)$row['active'] ? t('Active') : t('Inactive')) ?></td>
        <td><?= (int)$row['used'] ?></td>
        <td><div class="row-actions">
          <?= editLink('/admin?section=locations&edit_location=' . $row['id'], t('Edit location')) ?>
          <?= actionButton('location_toggle', ['location_id' => $row['id']], (int)$row['active'] ? t('Deactivate') : t('Activate')) ?>
          <?php if ((int)$row['used'] === 0): ?><?= actionButton('location_delete', ['location_id' => $row['id']], t('Delete location'), t('Delete this location?'), 'button button-soft danger-button', iconDelete()) ?><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
