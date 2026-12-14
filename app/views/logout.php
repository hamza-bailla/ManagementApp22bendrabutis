<?php
/** Logout confirmation (logging out is a POST so other sites cannot trigger it). */
renderAppStart($user, t('Log out'), '');
?>
<section class="card logout-card">
  <span class="eyebrow"><?= e(t('STAFF ACCESS')) ?></span>
  <h1><?= e(t('Log out?')) ?></h1>
  <p class="muted"><?= e(t('You will need to sign in again to access staff records.')) ?></p>
  <form method="post" action="/logout">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="logout">
    <button class="button button-primary"><?= e(t('Log out')) ?></button>
    <a class="button button-quiet" href="<?= e(homePath($user)) ?>"><?= e(t('Cancel')) ?></a>
  </form>
</section>
<?php renderAppEnd();
