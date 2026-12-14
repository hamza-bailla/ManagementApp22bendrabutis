<?php
/**
 * Time entry form, used by the employee dashboard/timesheet and by the admin correction screen.
 *
 * Expects:
 *   $entryForm = [
 *     'values'    => ['work_date'=>..., 'arrival_time'=>..., 'leaving_time'=>..., 'location_id'=>..., 'description'=>..., 'event_id'=>...],
 *     'locations' => [['id'=>..,'name'=>..,'active'=>..], ...],
 *     'events'    => [['id'=>..,'title'=>..,'event_date'=>..], ...],
 *     'min_date'  => 'Y-m-d' | null,
 *     'admin'     => bool,               // admin correction form (adds employee select + hidden fields)
 *     'employees' => [...],              // admin only
 *     'user_id'   => int|null,           // admin only: preselected employee
 *     'return_to' => string|null,        // admin only
 *   ]
 */
$values = $entryForm['values'];
$isAdminForm = !empty($entryForm['admin']);
?>
<form method="post" class="<?= $isAdminForm ? 'admin-form admin-form-grid' : 'entry-form' ?>" id="<?= $isAdminForm ? 'time-entry-form' : 'entry-form' ?>" action="<?= $isAdminForm ? '/admin?section=hours' : '/timesheet' ?>">
  <?= csrfField() ?>
  <?php if ($isAdminForm): ?>
    <input type="hidden" name="admin_action" value="time_entry_save">
    <?php if (!empty($entryForm['return_to'])): ?><input type="hidden" name="return_to" value="<?= e($entryForm['return_to']) ?>"><?php endif; ?>
    <label><?= e(t('Employee')) ?>
      <select name="user_id" required>
        <option value=""><?= e(t('Select employee')) ?></option>
        <?php foreach ($entryForm['employees'] as $person): ?>
          <option value="<?= (int)$person['id'] ?>" <?= (int)$person['id'] === (int)($entryForm['user_id'] ?? 0) ? 'selected' : '' ?>><?= e($person['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  <?php else: ?>
    <input type="hidden" name="action" value="save_entry">
  <?php endif; ?>

  <label><?= e(t('Work date')) ?>
    <input type="date" name="work_date" max="<?= e(date('Y-m-d')) ?>" <?= $entryForm['min_date'] ? 'min="' . e($entryForm['min_date']) . '"' : '' ?> value="<?= e($values['work_date']) ?>" required>
  </label>
  <div class="field-row">
    <label><?= e(t('Arrival')) ?><input type="time" name="arrival_time" value="<?= e(substr((string)$values['arrival_time'], 0, 5)) ?>" required></label>
    <label><?= e(t('Leaving')) ?><input type="time" name="leaving_time" value="<?= e(substr((string)$values['leaving_time'], 0, 5)) ?>" required></label>
  </div>
  <label><?= e(t('Location')) ?>
    <select name="location_id" required>
      <?php foreach ($entryForm['locations'] as $location): ?>
        <?php if (!(int)$location['active'] && (int)$location['id'] !== (int)$values['location_id'] && !$isAdminForm) continue; ?>
        <option value="<?= (int)$location['id'] ?>" <?= (int)$location['id'] === (int)$values['location_id'] ? 'selected' : '' ?>><?= e(t($location['name'])) ?><?= (int)$location['active'] ? '' : ' (' . e(t('inactive')) . ')' ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label><?= e(t('Linked event')) ?> <span class="muted">(<?= e(t('optional')) ?>)</span>
    <select name="event_id">
      <option value=""><?= e(t('No event')) ?></option>
      <?php foreach ($entryForm['events'] as $event): ?>
        <option value="<?= (int)$event['id'] ?>" data-date="<?= e($event['event_date']) ?>" <?= (int)$event['id'] === (int)$values['event_id'] ? 'selected' : '' ?>><?= e(formatDay($event['event_date']) . ' · ' . $event['title']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="wide-label"><?= e(t('Description')) ?> <span class="muted">(<?= e(t('optional')) ?>)</span>
    <textarea name="description" maxlength="500" rows="3" placeholder="<?= e(t('What did you work on today?')) ?>"><?= e((string)$values['description']) ?></textarea>
  </label>
  <button class="button button-primary"><?= e(t('Save hours')) ?> <span>→</span></button>
  <p class="form-footnote"><?= e(t('Hours are calculated automatically from your arrival and leaving time.')) ?></p>
</form>
