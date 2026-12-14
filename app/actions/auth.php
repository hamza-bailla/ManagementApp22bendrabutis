<?php

declare(strict_types=1);

/*
 * Login, logout, forgot/reset password and invitation acceptance.
 * Error messages are deliberately generic: they never reveal whether an e-mail address has an account.
 */

function handleLogin(): never
{
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if (RateLimiter::tooMany('login_email', $email) || RateLimiter::tooMany('login_ip', requestIp())) {
        throw new InvalidArgumentException(t('Too many sign-in attempts. Please wait 15 minutes and try again.'));
    }

    $user = fetchRow('SELECT id, name, email, password, role, status, locale, session_version FROM users WHERE email = ? LIMIT 1', [$email]);
    // Always run password_verify, even for unknown e-mails, so response time does not reveal accounts.
    $hash = $user['password'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    $passwordOk = password_verify($password, $hash);

    if (!$user || !$passwordOk || $user['status'] !== 'active') {
        RateLimiter::hit('login_email', $email);
        RateLimiter::hit('login_ip', requestIp());
        throw new InvalidArgumentException(t('Email or password is incorrect.'));
    }

    RateLimiter::clear('login_email', $email);
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    unset($_SESSION['guest_locale']);
    signIn($user);
    redirect(homePath($user));
}

function handleLogout(): never
{
    signOut();
    redirect('/');
}

function handleForgotPassword(): never
{
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $genericNotice = t('If an active account exists for that email, a reset link has been sent. It is valid for 60 minutes.');

    if (RateLimiter::tooMany('password_reset', requestIp()) || RateLimiter::tooMany('password_reset', $email)) {
        throw new InvalidArgumentException(t('Too many requests. Please wait and try again later.'));
    }
    RateLimiter::hit('password_reset', requestIp());
    RateLimiter::hit('password_reset', $email);

    $user = filter_var($email, FILTER_VALIDATE_EMAIL)
        ? fetchRow("SELECT id, email, locale FROM users WHERE email = ? AND status = 'active'", [$email])
        : null;
    if ($user) {
        $token = bin2hex(random_bytes(32));
        $minutes = appSettings()['password_reset_minutes'];
        $pdo = db();
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$user['id']]);
        $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)')
            ->execute([$user['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + $minutes * 60)]);
        $link = appUrl() . '/reset-password?token=' . $token;
        $locale = $user['locale'];
        Mailer::send(
            $user['email'],
            t('Reset your password', [], $locale) . ' · 22 Bendra Būtis',
            t("Someone asked to reset the password of your 22 Bendra Būtis staff account.\n\nOpen this link within {minutes} minutes to choose a new password:\n{link}\n\nIf you did not ask for this, ignore this e-mail.", ['minutes' => $minutes, 'link' => $link], $locale)
        );
    }
    flash($genericNotice);
    redirect('/forgot-password');
}

/** The valid, unused reset request for a token, or null. */
function findPasswordReset(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return fetchRow("SELECT r.id, r.user_id FROM password_resets r JOIN users u ON u.id = r.user_id
        WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW() AND u.status = 'active'", [hash('sha256', $token)]);
}

function handleResetPassword(): never
{
    $token = (string)($_POST['token'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    if ($problem = passwordProblem($password)) {
        throw new InvalidArgumentException($problem);
    }
    if (!hash_equals($password, (string)($_POST['password_confirmation'] ?? ''))) {
        throw new InvalidArgumentException(t('Passwords do not match.'));
    }
    $reset = findPasswordReset($token);
    if (!$reset) {
        throw new InvalidArgumentException(t('This reset link is invalid or has expired. Request a new one.'));
    }
    $pdo = db();
    $pdo->beginTransaction();
    // session_version + 1 signs the account out everywhere.
    $pdo->prepare('UPDATE users SET password = ?, session_version = session_version + 1 WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([$reset['id']]);
    $pdo->commit();
    flash(t('Your password has been changed. You can sign in now.'));
    redirect('/');
}

/** The pending invitation for a token, or null. */
function findInvitation(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return fetchRow("SELECT i.id AS invitation_id, u.id, u.name, u.email, u.role, u.locale, u.session_version
        FROM invitations i JOIN users u ON u.id = i.user_id
        WHERE i.token_hash = ? AND i.accepted_at IS NULL AND i.expires_at > NOW() AND u.status = 'pending' LIMIT 1", [hash('sha256', $token)]);
}

function handleAcceptInvitation(): never
{
    if (RateLimiter::tooMany('invitation', requestIp())) {
        throw new InvalidArgumentException(t('Too many requests. Please wait and try again later.'));
    }
    RateLimiter::hit('invitation', requestIp());

    $password = (string)($_POST['password'] ?? '');
    if ($problem = passwordProblem($password)) {
        throw new InvalidArgumentException($problem);
    }
    if (!hash_equals($password, (string)($_POST['password_confirmation'] ?? ''))) {
        throw new InvalidArgumentException(t('Passwords do not match.'));
    }
    $invite = findInvitation((string)($_POST['token'] ?? ''));
    if (!$invite) {
        throw new InvalidArgumentException(t('This invitation is invalid or has expired. Ask the administrator to send a new one.'));
    }
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare("UPDATE users SET password = ?, status = 'active' WHERE id = ? AND status = 'pending'")
        ->execute([password_hash($password, PASSWORD_DEFAULT), $invite['id']]);
    $pdo->prepare('UPDATE invitations SET accepted_at = NOW() WHERE id = ?')->execute([$invite['invitation_id']]);
    $pdo->commit();
    signIn($invite);
    redirect(homePath($invite));
}
