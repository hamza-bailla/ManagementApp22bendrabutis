<?php

declare(strict_types=1);

/*
 * Create the first administrator (there is no public registration).
 *   php app/create-admin.php
 * You are asked for the name, e-mail and password; the password is not shown on screen history.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/bootstrap.php';

$name = trim((string)readline('Admin name: '));
$email = mb_strtolower(trim((string)readline('Admin email: ')));
$password = (string)readline('Password (12+ characters, upper/lowercase, number, symbol): ');

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Provide a name and a valid email.\n");
    exit(1);
}
if ($problem = passwordProblem($password)) {
    fwrite(STDERR, $problem . "\n");
    exit(1);
}
if (fetchRow('SELECT id FROM users WHERE email = ?', [$email])) {
    fwrite(STDERR, "An account with that email already exists.\n");
    exit(1);
}
db()->prepare("INSERT INTO users (name, email, password, role, status, locale) VALUES (?, ?, ?, 'admin', 'active', 'lt')")
    ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
fwrite(STDOUT, "Administrator created. Sign in at " . appUrl() . "\n");
