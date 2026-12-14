<?php

declare(strict_types=1);

// ------------------------------------------------------------------ output

/** Escape text for HTML. */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL of a file in public/assets with a cache-busting version that changes only when the file changes. */
function asset(string $file): string
{
    $path = dirname(__DIR__) . '/public/assets/' . $file;
    $version = is_file($path) ? (string)filemtime($path) : '1';
    return '/assets/' . $file . '?v=' . $version;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function abort(int $code, string $message = ''): never
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=UTF-8');
    exit($message !== '' ? $message : ($code === 404 ? 'Not found' : 'Forbidden'));
}

// ------------------------------------------------------------------ session, CSRF, flash

function csrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrfField(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrfToken()) . '">';
}

function verifyCsrf(): void
{
    $sent = (string)($_POST['_csrf'] ?? '');
    if (!hash_equals(csrfToken(), $sent)) {
        abort(419, t('Session expired. Please reload and try again.'));
    }
}

function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

function takeFlash(): ?string
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $message;
}

// ------------------------------------------------------------------ authentication

/** The signed-in user (from the session), or null. */
function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** Store a freshly authenticated user in a new session id. */
function signIn(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'locale' => $user['locale'],
        'session_version' => (int)$user['session_version'],
    ];
    $_SESSION['last_activity'] = time();
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
}

function signOut(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/**
 * Re-check the session user against the database on every request:
 * a deactivated account, a changed role or "log out other devices" takes effect immediately.
 */
function refreshCurrentUser(): ?array
{
    $user = currentUser();
    if (!$user) {
        return null;
    }
    $q = db()->prepare('SELECT id, name, email, role, status, locale, session_version FROM users WHERE id = ?');
    $q->execute([$user['id']]);
    $fresh = $q->fetch();
    if (!$fresh || $fresh['status'] !== 'active' || (int)$fresh['session_version'] !== (int)($user['session_version'] ?? 0)) {
        return null;
    }
    $_SESSION['user'] = array_merge($user, [
        'name' => $fresh['name'],
        'email' => $fresh['email'],
        'role' => $fresh['role'],
        'locale' => $fresh['locale'],
    ]);
    return $_SESSION['user'];
}

function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        redirect('/');
    }
    return $user;
}

function requireAdmin(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'admin') {
        abort(403);
    }
    return $user;
}

function requireEmployee(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'employee') {
        abort(403);
    }
    return $user;
}

function homePath(array $user): string
{
    return $user['role'] === 'admin' ? '/admin' : '/dashboard';
}

// ------------------------------------------------------------------ validation

function isValidDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function isValidMonth(string $value): bool
{
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1;
}

/** HH:MM (24 h) or HH:MM:SS */
function isValidTime(string $value): bool
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value) === 1;
}

/** Returns an error message, or null when the password is strong enough. */
function passwordProblem(string $password): ?string
{
    if (mb_strlen($password) < 12 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)
        || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        return t('Use at least 12 characters with uppercase, lowercase, a number, and a symbol.');
    }
    return null;
}

/** Whole minutes between two HH:MM times on the same day. */
function minutesBetween(string $arrival, string $leaving): int
{
    if (!isValidTime($arrival) || !isValidTime($leaving)) {
        throw new InvalidArgumentException(t('Enter arrival and leaving times as HH:MM.'));
    }
    [$ah, $am] = array_map('intval', explode(':', $arrival));
    [$lh, $lm] = array_map('intval', explode(':', $leaving));
    $minutes = ($lh * 60 + $lm) - ($ah * 60 + $am);
    if ($minutes <= 0) {
        throw new InvalidArgumentException(t('Leaving time must be later than arrival time on the same day.'));
    }
    return $minutes;
}

/** 485 -> "8:05" */
function formatMinutes(int $minutes): string
{
    $sign = $minutes < 0 ? '-' : '';
    $minutes = abs($minutes);
    return sprintf('%s%d:%02d', $sign, intdiv($minutes, 60), $minutes % 60);
}

/** Integer ids from a posted array, unique and positive. */
function postedIds(string $field): array
{
    $values = $_POST[$field] ?? [];
    if (!is_array($values)) {
        return [];
    }
    return array_values(array_unique(array_filter(array_map('intval', $values), static fn(int $id) => $id > 0)));
}

function requestIp(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? 'cli');
}

// ------------------------------------------------------------------ activity log

/**
 * Record an administrative change. Old/new values are stored as JSON.
 * Never put passwords or tokens in $old/$new.
 */
function logActivity(int $actorId, string $action, string $subjectType, int $subjectId, ?array $old = null, ?array $new = null): void
{
    db()->prepare('INSERT INTO activity_logs (actor_id, action, subject_type, subject_id, old_values, new_values) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([
            $actorId,
            $action,
            $subjectType,
            $subjectId,
            $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
}

/** Fetch one row as an array (or null). */
function fetchRow(string $sql, array $params = []): ?array
{
    $q = db()->prepare($sql);
    $q->execute($params);
    $row = $q->fetch();
    return $row === false ? null : $row;
}

function fetchAllRows(string $sql, array $params = []): array
{
    $q = db()->prepare($sql);
    $q->execute($params);
    return $q->fetchAll();
}

// ------------------------------------------------------------------ images

/** Remove EXIF (APP1), Photoshop (APP13) and comment segments from a JPEG. */
function stripJpegMetadata(string $jpeg): string
{
    if (substr($jpeg, 0, 2) !== "\xFF\xD8") {
        throw new InvalidArgumentException(t('The uploaded photo is not a valid JPEG image.'));
    }
    $output = substr($jpeg, 0, 2);
    $offset = 2;
    $length = strlen($jpeg);
    while ($offset < $length) {
        if (ord($jpeg[$offset]) !== 0xFF) {
            throw new InvalidArgumentException(t('The JPEG photo is malformed.'));
        }
        $markerStart = $offset;
        while ($offset < $length && ord($jpeg[$offset]) === 0xFF) {
            $offset++;
        }
        if ($offset >= $length) {
            break;
        }
        $marker = ord($jpeg[$offset]);
        $offset++;
        if ($marker === 0xD9) {
            $output .= substr($jpeg, $markerStart, $offset - $markerStart);
            break;
        }
        if ($marker === 0xD8 || ($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01) {
            $output .= substr($jpeg, $markerStart, $offset - $markerStart);
            continue;
        }
        if ($offset + 2 > $length) {
            throw new InvalidArgumentException(t('The JPEG photo is malformed.'));
        }
        $segmentLength = unpack('n', substr($jpeg, $offset, 2))[1];
        if ($segmentLength < 2 || $offset + $segmentLength > $length) {
            throw new InvalidArgumentException(t('The JPEG photo is malformed.'));
        }
        $segment = substr($jpeg, $markerStart, ($offset - $markerStart) + $segmentLength);
        if ($marker !== 0xE1 && $marker !== 0xED && $marker !== 0xFE) {
            $output .= $segment;
        }
        $offset += $segmentLength;
        if ($marker === 0xDA) {
            $output .= substr($jpeg, $offset);
            break;
        }
    }
    return $output;
}

function avatarFile(int $userId): string
{
    return dirname(__DIR__) . '/storage/avatars/' . $userId . '.jpg';
}

/** Initials for the avatar fallback: "Rugilė Petraitė" -> "RP". */
function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $letters !== '' ? $letters : '?';
}
