<?php
require_once dirname(__DIR__) . '/actions/auth.php';
$token = (string)($_GET['invite'] ?? '');
$invite = findInvitation($token);
if (!$invite && !$error) {
    $error = t('This invitation is invalid or has expired. Ask the administrator to send a new one.');
}
renderGuestStart(t('Staff invitation'));
?>
<section class="login-wrap">
  <div class="login-intro">
    <span class="eyebrow"><?= e(t('STAFF INVITATION')) ?></span>
    <h1><?= e(t('Set your')) ?><br><em><?= e(t('password.')) ?></em></h1>
    <p><?= e(t('Choose a secure password to activate your staff account.')) ?></p>
  </div>
  <?php if ($invite): ?>
  <form class="card login-card" method="post" action="/?invite=<?= e($token) ?>">
    <h2><?= e(t('Finish setup')) ?></h2>
    <p class="muted"><?= e($invite['email']) ?></p>
    <?php renderAlerts($error, null); ?>
    <?= csrfField() ?>
    <input type="hidden" name="action" value="accept_invitation">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <label><?= e(t('Password')) ?><input type="password" name="password" minlength="12" autocomplete="new-password" required></label>
    <label><?= e(t('Confirm password')) ?><input type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required></label>
    <small class="muted"><?= e(t('Use at least 12 characters with uppercase, lowercase, a number, and a symbol.')) ?></small>
    <button class="button button-primary button-wide"><?= e(t('Activate account')) ?> <span>→</span></button>
  </form>
  <?php else: ?>
  <div class="card login-card">
    <?php renderAlerts($error, null); ?>
    <a class="button button-primary button-wide" href="/"><?= e(t('Back to sign in')) ?></a>
  </div>
  <?php endif; ?>
</section>
<?php renderGuestEnd();
