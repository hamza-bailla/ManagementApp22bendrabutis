<?php

declare(strict_types=1);

/*
 * Emergency password reset for an administrator, over SSH:
 *   php app/reset-admin-password.php
 * (Staff normally use "Forgot password?" on the login page.)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/bootstrap.php';

$email = mb_strtolower(trim((string)readline('Admin email: ')));
$admin = fetchRow("SELECT id FROM users WHERE email = ? AND role = 'admin' AND status = 'active'", [$email]);
if (!$admin) {
    fwrite(STDERR, "No active administrator was found for that email.\n");
    exit(1);
}
$password = (string)readline('New password (12+ characters, upper/lowercase, number, symbol): ');
if ($problem = passwordProblem($password)) {
    fwrite(STDERR, $problem . "\n");
    exit(1);
}
if (!hash_equals($password, (string)readline('Confirm new password: '))) {
    fwrite(STDERR, "Passwords do not match. No changes were made.\n");
    exit(1);
}
// session_version + 1 signs the account out on every device.
db()->prepare('UPDATE users SET password = ?, session_version = session_version + 1 WHERE id = ?')
    ->execute([password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
fwrite(STDOUT, "Administrator password updated.\n");
