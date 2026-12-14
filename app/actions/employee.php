<?php

declare(strict_types=1);

/* Actions an employee performs on their OWN data. The user id always comes from the session. */

function handleSaveEntry(array $employee): never
{
    $result = TimeEntryService::save((int)$employee['id'], $_POST, $employee);
    flash(t('Hours saved.'));
    redirect('/timesheet?month=' . substr($result['new']['work_date'], 0, 7));
}

function handleCompleteTask(array $employee): never
{
    $assignmentId = (int)($_POST['assignment_id'] ?? 0);
    $note = trim((string)($_POST['note'] ?? ''));
    if (mb_strlen($note) > 500) {
        throw new InvalidArgumentException(t('The note must be 500 characters or fewer.'));
    }
    // "AND user_id = ?" makes sure an employee can only complete their own assignment.
    $q = db()->prepare("UPDATE task_assignments SET status = 'done', completed_at = NOW(), note = ? WHERE id = ? AND user_id = ? AND status = 'pending'");
    $q->execute([$note === '' ? null : $note, $assignmentId, $employee['id']]);
    if ($q->rowCount() === 0) {
        throw new InvalidArgumentException(t('Task assignment not found.'));
    }
    flash(t('Task marked done.'));
    redirect('/tasks');
}

/** EN / LT switch in the top bar: saves the choice on the account and returns to the same page. */
function handleSetLocale(array $user): never
{
    $locale = (string)($_POST['locale'] ?? '');
    if (!isset(appSettings()['locales'][$locale])) {
        throw new InvalidArgumentException(t('Choose a supported language.'));
    }
    db()->prepare('UPDATE users SET locale = ? WHERE id = ?')->execute([$locale, (int)$user['id']]);
    $_SESSION['user']['locale'] = $locale;

    // Only a path on this site ("/admin?section=hours"), never "//other.site" or "https://...".
    $back = (string)($_POST['return_to'] ?? '');
    redirect(preg_match('#^/(?!/)[\w\-/]*(\?[\w=\-&%.+,]*)?$#', $back) ? $back : homePath($user));
}

function handleProfileUpdate(array $user): never
{
    $pdo = db();
    $userId = (int)$user['id'];

    $locale = (string)($_POST['locale'] ?? 'lt');
    if (!isset(appSettings()['locales'][$locale])) {
        throw new InvalidArgumentException(t('Choose a supported language.'));
    }

    // Password change (optional).
    $newPassword = (string)($_POST['new_password'] ?? '');
    if ($newPassword !== '') {
        if ($problem = passwordProblem($newPassword)) {
            throw new InvalidArgumentException($problem);
        }
        if (!hash_equals($newPassword, (string)($_POST['password_confirmation'] ?? ''))) {
            throw new InvalidArgumentException(t('New passwords do not match.'));
        }
        $currentHash = (string)fetchRow('SELECT password FROM users WHERE id = ?', [$userId])['password'];
        if (!password_verify((string)($_POST['current_password'] ?? ''), $currentHash)) {
            throw new InvalidArgumentException(t('Current password is incorrect.'));
        }
        $logoutOthers = isset($_POST['logout_other_devices']);
        $pdo->prepare('UPDATE users SET password = ?' . ($logoutOthers ? ', session_version = session_version + 1' : '') . ' WHERE id = ?')
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
        if ($logoutOthers) {
            $_SESSION['user']['session_version'] = (int)fetchRow('SELECT session_version FROM users WHERE id = ?', [$userId])['session_version'];
        }
        session_regenerate_id(true);
    }

    // Photo: remove, or replace.
    if (isset($_POST['remove_avatar'])) {
        if (is_file(avatarFile($userId))) {
            unlink(avatarFile($userId));
        }
        $pdo->prepare('UPDATE users SET avatar_path = NULL WHERE id = ?')->execute([$userId]);
    } elseif (isset($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
        saveAvatar($userId, $_FILES['avatar']);
        $pdo->prepare('UPDATE users SET avatar_path = ? WHERE id = ?')->execute(['avatars/' . $userId . '.jpg', $userId]);
    }

    $pdo->prepare('UPDATE users SET locale = ? WHERE id = ?')->execute([$locale, $userId]);
    $_SESSION['user']['locale'] = $locale;

    flash(t('Profile saved.'));
    redirect($user['role'] === 'admin' ? '/admin?section=profile' : '/profile');
}

/**
 * Validate and store a profile photo as a JPEG of at most 512 px, without metadata.
 * Normally the browser has already resized it (public/assets/app.js). If PHP GD is available,
 * the server can also resize JPG, PNG and WebP uploads itself (when JavaScript is off).
 */
function saveAvatar(int $userId, array $upload): void
{
    if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 2 * 1024 * 1024 || !is_uploaded_file($upload['tmp_name'])) {
        throw new InvalidArgumentException(t('Profile photo must be a JPG, PNG or WebP image smaller than 2 MB.'));
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new InvalidArgumentException(t('Profile photo must be a JPG, PNG or WebP image smaller than 2 MB.'));
    }
    $size = @getimagesize($upload['tmp_name']);
    if (!$size) {
        throw new InvalidArgumentException(t('Profile photo must be a JPG, PNG or WebP image smaller than 2 MB.'));
    }

    if ($mime === 'image/jpeg' && $size[0] <= 512 && $size[1] <= 512) {
        $jpeg = stripJpegMetadata((string)file_get_contents($upload['tmp_name']));
    } elseif (function_exists('imagecreatefromstring')) {
        $jpeg = resizeToJpeg((string)file_get_contents($upload['tmp_name']), 512);
    } else {
        throw new InvalidArgumentException(t('The photo must be resized by the browser before upload. Please enable JavaScript and try again.'));
    }

    $directory = dirname(__DIR__, 2) . '/storage/avatars';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create private photo storage.');
    }
    if (file_put_contents(avatarFile($userId), $jpeg, LOCK_EX) === false) {
        throw new RuntimeException('Could not save the profile photo.');
    }
}

/** Server-side resize with GD (re-encoding also drops all metadata). */
function resizeToJpeg(string $bytes, int $max): string
{
    $source = @imagecreatefromstring($bytes);
    if (!$source) {
        throw new InvalidArgumentException(t('Profile photo must be a JPG, PNG or WebP image smaller than 2 MB.'));
    }
    $width = imagesx($source);
    $height = imagesy($source);
    $scale = min(1, $max / max($width, $height));
    $newWidth = max(1, (int)round($width * $scale));
    $newHeight = max(1, (int)round($height * $scale));
    $canvas = imagecreatetruecolor($newWidth, $newHeight);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
    ob_start();
    imagejpeg($canvas, null, 86);
    return (string)ob_get_clean();
}
