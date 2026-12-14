<?php
/** Logged-out home page: only the login screen (SPEC Part 5). */
$notice = takeFlash();
renderGuestStart(t('Sign in'));
?>
<section class="login-wrap">
  <div class="login-intro">
    <span class="eyebrow"><?= e(t('STAFF ACCESS ONLY')) ?></span>
    <h1><?= e(t('Working hours,')) ?><br><em><?= e(t('made simple.')) ?></em></h1>
    <p><?= e(t('Sign in to record your hours and keep up with the team.')) ?></p>
  </div>
  <form class="card login-card" method="post" action="/">
    <h2><?= e(t('Welcome back')) ?></h2>
    <p class="muted"><?= e(t('Use your staff account to continue.')) ?></p>
    <?php renderAlerts($error, $notice); ?>
    <?= csrfField() ?>
    <input type="hidden" name="action" value="login">
    <label><?= e(t('Email')) ?><input type="email" name="email" autocomplete="username" value="<?= e((string)($_POST['email'] ?? '')) ?>" required></label>
    <label><?= e(t('Password')) ?><input type="password" name="password" autocomplete="current-password" required></label>
    <button class="button button-primary button-wide"><?= e(t('Sign in')) ?> <span>→</span></button>
    <p class="form-footnote"><a href="/forgot-password"><?= e(t('Forgot password?')) ?></a></p>
    <p class="staff-note"><?= e(t('Staff access only')) ?></p>
  </form>
</section>
<?php renderGuestEnd();
