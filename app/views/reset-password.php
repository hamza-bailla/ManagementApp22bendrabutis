<?php
require_once dirname(__DIR__) . '/actions/auth.php';
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$validReset = findPasswordReset($token) !== null;
if (!$validReset && !$error) {
    $error = t('This reset link is invalid or has expired. Request a new one.');
}
renderGuestStart(t('Choose a new password'));
?>
<section class="login-wrap">
  <div class="login-intro">
    <span class="eyebrow"><?= e(t('PASSWORD HELP')) ?></span>
    <h1><?= e(t('Choose a new')) ?><br><em><?= e(t('password.')) ?></em></h1>
    <p><?= e(t('Use at least 12 characters with uppercase, lowercase, a number, and a symbol.')) ?></p>
  </div>
  <?php if ($validReset): ?>
  <form class="card login-card" method="post" action="/reset-password?token=<?= e($token) ?>">
    <h2><?= e(t('New password')) ?></h2>
    <?php renderAlerts($error, null); ?>
    <?= csrfField() ?>
    <input type="hidden" name="action" value="reset_password">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <label><?= e(t('New password')) ?><input type="password" name="password" minlength="12" autocomplete="new-password" required></label>
    <label><?= e(t('Confirm new password')) ?><input type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required></label>
    <button class="button button-primary button-wide"><?= e(t('Save password')) ?> <span>→</span></button>
  </form>
  <?php else: ?>
  <div class="card login-card">
    <?php renderAlerts($error, null); ?>
    <a class="button button-primary button-wide" href="/forgot-password"><?= e(t('Request a new link')) ?></a>
  </div>
  <?php endif; ?>
</section>
<?php renderGuestEnd();
