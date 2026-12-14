<?php
$notice = takeFlash();
renderGuestStart(t('Forgot password'));
?>
<section class="login-wrap">
  <div class="login-intro">
    <span class="eyebrow"><?= e(t('PASSWORD HELP')) ?></span>
    <h1><?= e(t('Forgot your')) ?><br><em><?= e(t('password?')) ?></em></h1>
    <p><?= e(t('Enter your work email. If it belongs to an active staff account, we will send you a link to choose a new password.')) ?></p>
  </div>
  <form class="card login-card" method="post" action="/forgot-password">
    <h2><?= e(t('Reset password')) ?></h2>
    <?php renderAlerts($error, $notice); ?>
    <?= csrfField() ?>
    <input type="hidden" name="action" value="forgot_password">
    <label><?= e(t('Email')) ?><input type="email" name="email" autocomplete="username" required></label>
    <button class="button button-primary button-wide"><?= e(t('Send reset link')) ?> <span>→</span></button>
    <p class="form-footnote"><a href="/">← <?= e(t('Back to sign in')) ?></a></p>
  </form>
</section>
<?php renderGuestEnd();
