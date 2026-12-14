<?php
/** Employee profile page (admins see the same form inside /admin?section=profile). */
$notice = takeFlash();
renderAppStart($user, t('My profile'), 'profile');
?>
<div class="admin-page-heading"><div><span class="eyebrow"><?= e(t('ACCOUNT')) ?></span><h1><?= e(t('My profile')) ?></h1><p><?= e(t('Manage your password, photo, and language.')) ?></p></div></div>
<?php renderAlerts($error, $notice); ?>
<?php require __DIR__ . '/partials/profile-form.php'; ?>
<?php renderAppEnd();
