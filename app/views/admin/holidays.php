<?php
/** Public holidays (loaded per year) and custom holiday packs (one or more non-working days). */
$year = (int)($_GET['year'] ?? date('Y'));
if ($year < 2000 || $year > 2100) {
    $year = (int)date('Y');
}
$packs = fetchAllRows('SELECT g.id, g.name, g.start_date, g.end_date, g.exclude_weekends, COUNT(h.id) AS days
    FROM holiday_groups g LEFT JOIN holidays h ON h.holiday_group_id = g.id
    WHERE g.end_date >= ? AND g.start_date <= ? GROUP BY g.id ORDER BY g.start_date', [$year . '-01-01', $year . '-12-31']);
$public = fetchAllRows('SELECT id, holiday_date, name FROM holidays WHERE holiday_group_id IS NULL AND holiday_date BETWEEN ? AND ? ORDER BY holiday_date', [$year . '-01-01', $year . '-12-31']);
$editing = isset($_GET['edit_holiday_pack']) ? fetchRow('SELECT * FROM holiday_groups WHERE id = ?', [(int)$_GET['edit_holiday_pack']]) : null;
?>
<section class="admin-panel">
  <div class="panel-heading">
    <div><h2><?= e(t('Holidays {year}', ['year' => $year])) ?></h2><p class="muted"><?= e(t('Public holidays and custom non-working dates are greyed in every timesheet and never count as missing.')) ?></p></div>
    <form method="get" class="inline-filter"><input type="hidden" name="section" value="holidays"><input type="number" name="year" min="2000" max="2100" value="<?= $year ?>"><button class="button button-soft"><?= e(t('View')) ?></button></form>
  </div>
  <?= actionButton('holidays_load_public', ['year' => $year], t('Load Lithuanian public holidays for {year}', ['year' => $year]), '', 'button button-primary') ?>
</section>

<section class="admin-panel">
  <h2><?= e($editing ? t('Edit holiday pack') : t('Add holiday pack')) ?></h2>
  <form method="post" class="admin-form admin-form-grid" data-modal-title="<?= e($editing ? t('Edit holiday pack') : t('Add holiday pack')) ?>" data-modal-trigger="<?= e(t('Add holiday pack')) ?>" <?= $editing ? 'data-modal-open="1"' : '' ?>>
    <?= csrfField() ?>
    <input type="hidden" name="admin_action" value="<?= $editing ? 'holiday_pack_update' : 'holiday_pack_create' ?>">
    <?php if ($editing): ?><input type="hidden" name="holiday_pack_id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
    <label><?= e(t('Name')) ?><input name="name" maxlength="160" value="<?= e($editing['name'] ?? '') ?>" required></label>
    <label><?= e(t('From')) ?><input type="date" name="start_date" value="<?= e($editing['start_date'] ?? '') ?>" required></label>
    <label><?= e(t('Until')) ?><input type="date" name="end_date" value="<?= e($editing['end_date'] ?? '') ?>" required></label>
    <label class="check-label wide-label"><input type="checkbox" name="exclude_weekends" value="1" <?= (int)($editing['exclude_weekends'] ?? 0) ? 'checked' : '' ?>> <?= e(t('Exclude Saturdays and Sundays from this holiday pack')) ?></label>
    <button class="button button-primary"><?= e($editing ? t('Save holiday pack') : t('Add holiday pack')) ?></button>
    <?php if ($editing): ?><a class="button button-soft" href="/admin?section=holidays&amp;year=<?= $year ?>"><?= e(t('Cancel')) ?></a><?php endif; ?>
  </form>
  <p class="admin-note"><?= e(t('One pack can cover one day or a long range (for example a summer closure). Dates that are already public holidays are skipped.')) ?></p>
</section>

<section class="admin-panel">
  <h2><?= e(t('Custom holiday packs')) ?></h2>
  <?php if (!$packs): ?><div class="admin-empty"><?= e(t('No custom non-working dates in {year}.', ['year' => $year])) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Name')) ?></th><th><?= e(t('From')) ?></th><th><?= e(t('Until')) ?></th><th><?= e(t('Non-working days')) ?></th><th><?= e(t('Manage')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($packs as $pack): ?>
      <tr><td><?= e($pack['name']) ?></td><td><?= e($pack['start_date']) ?></td><td><?= e($pack['end_date']) ?></td>
        <td><?= (int)$pack['days'] ?><?= (int)$pack['exclude_weekends'] ? ' · ' . e(t('weekends excluded')) : '' ?></td>
        <td><div class="row-actions"><?= editLink('/admin?section=holidays&year=' . $year . '&edit_holiday_pack=' . $pack['id'], t('Edit holiday pack')) ?>
          <?= actionButton('holiday_pack_delete', ['holiday_pack_id' => $pack['id']], t('Delete holiday pack'), t('Delete this holiday pack and all its dates?'), 'button button-soft danger-button', iconDelete()) ?></div></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="admin-panel">
  <h2><?= e(t('Lithuanian public holidays')) ?></h2>
  <?php if (!$public): ?><div class="admin-empty"><?= e(t('No public holidays loaded for {year}. Use the button above.', ['year' => $year])) ?></div><?php else: ?>
  <form method="post" class="bulk-form" onsubmit="return confirm(<?= e(json_encode(t('Delete the selected holiday dates?'), JSON_UNESCAPED_UNICODE)) ?>)">
    <?= csrfField() ?><input type="hidden" name="admin_action" value="holiday_delete">
    <div class="admin-table-scroll"><table class="admin-table">
      <thead><tr><th></th><th><?= e(t('Date')) ?></th><th><?= e(t('Holiday')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($public as $holiday): ?>
        <tr><td><input type="checkbox" name="holiday_ids[]" value="<?= (int)$holiday['id'] ?>" aria-label="<?= e($holiday['name']) ?>"></td>
          <td><?= e(formatLongDate($holiday['holiday_date'])) ?></td><td><?= e($holiday['name']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <button class="button button-soft danger-button"><?= e(t('Delete selected')) ?></button>
  </form>
  <?php endif; ?>
</section>
