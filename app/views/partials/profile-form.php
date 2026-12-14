<?php
$hasAvatar = is_file(avatarFile((int)$user['id']));
?>
<section class="admin-panel profile-panel">
  <div class="profile-panel-heading"><h2><?= e(t('Profile settings')) ?></h2><a class="button button-quiet" href="/logout"><?= e(t('Log out')) ?></a></div>
  <div class="profile-avatar-wrap">
    <?php if ($hasAvatar): ?>
      <img class="profile-avatar" src="/avatar?v=<?= filemtime(avatarFile((int)$user['id'])) ?>" alt="<?= e(t('Profile photo')) ?>">
    <?php else: ?>
      <span class="profile-avatar profile-initials"><?= e(initials($user['name'])) ?></span>
    <?php endif; ?>
    <span><strong><?= e($user['name']) ?></strong><small><?= e($user['email']) ?></small></span>
  </div>
  <form id="profile-form" method="post" enctype="multipart/form-data" class="admin-form admin-form-grid" action="<?= $user['role'] === 'admin' ? '/admin?section=profile' : '/profile' ?>">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="profile_update">
    <label><?= e(t('Interface language')) ?>
      <select name="locale">
        <?php foreach (appSettings()['locales'] as $code => $label): ?>
          <option value="<?= e($code) ?>" <?= ($user['locale'] ?? 'lt') === $code ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= e(t('Profile photo')) ?>
      <input id="avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp">
      <small><?= e(t('JPG, PNG or WebP · maximum 2 MB')) ?></small>
    </label>
    <?php if ($hasAvatar): ?>
      <label class="check-label wide-label"><input type="checkbox" name="remove_avatar" value="1"> <?= e(t('Remove my photo (show initials instead)')) ?></label>
    <?php endif; ?>
    <label><?= e(t('Current password')) ?><input type="password" name="current_password" autocomplete="current-password"><small><?= e(t('Required only when changing your password.')) ?></small></label>
    <label><?= e(t('New password')) ?><input type="password" name="new_password" minlength="12" autocomplete="new-password"><small><?= e(t('Use at least 12 characters with uppercase, lowercase, a number, and a symbol.')) ?></small></label>
    <label><?= e(t('Confirm new password')) ?><input type="password" name="password_confirmation" minlength="12" autocomplete="new-password"></label>
    <label class="check-label wide-label"><input type="checkbox" name="logout_other_devices" value="1" checked> <?= e(t('Log out my other devices when the password changes')) ?></label>
    <button class="button button-primary"><?= e(t('Save profile')) ?></button>
  </form>
</section>
