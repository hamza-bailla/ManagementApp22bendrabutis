<?php
/** Logged-out home page: only the login screen (SPEC Part 5). */
$notice = takeFlash();
renderGuestStart(t('Sign in'));
?>
<section class="auth-welcome">
  <h1><?= e(t('Welcome to 22 Bendra Būtis')) ?></h1>
  <p class="auth-lead"><?= e(t('Sign in with your staff account to record your hours and follow your team.')) ?></p>

  <form class="auth-form" method="post" action="/">
    <?php renderAlerts($error, $notice); ?>
    <?= csrfField() ?>
    <input type="hidden" name="action" value="login">
    <label><?= e(t('Email')) ?><input type="email" name="email" autocomplete="username" value="<?= e((string)($_POST['email'] ?? '')) ?>" required></label>
    <label><?= e(t('Password')) ?><input type="password" name="password" autocomplete="current-password" required></label>
    <button class="button button-primary button-wide"><?= e(t('Sign in')) ?></button>
    <p class="auth-fineprint"><?= e(t('Staff access only. Accounts are created by an administrator.')) ?> <a href="/forgot-password"><?= e(t('Forgot password?')) ?></a></p>
  </form>
</section>

<section class="auth-features" aria-label="<?= e(t('What you can do')) ?>">
  <div class="auth-feature"><span class="auth-feature-icon"><?= uiIcon('clock') ?></span><p><?= e(t('All your working hours in one place')) ?></p></div>
  <div class="auth-feature"><span class="auth-feature-icon"><?= uiIcon('chart') ?></span><p><?= e(t('Follow your targets, tasks and events')) ?></p></div>
  <div class="auth-feature"><span class="auth-feature-icon"><?= uiIcon('lock') ?></span><p><?= e(t('Stay')) ?> <em><?= e(t('safe and private')) ?></em></p></div>
</section>
<?php renderGuestEnd();
