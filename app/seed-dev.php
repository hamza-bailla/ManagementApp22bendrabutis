<?php

declare(strict_types=1);

/*
 * DEVELOPMENT ONLY: create the initial team (SPEC Part 3) with random passwords, plus public holidays.
 *   php app/seed-dev.php
 * The generated passwords are printed once. Never run this on the production database.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/bootstrap.php';

if (env('APP_ENV', 'production') !== 'local') {
    fwrite(STDERR, "Refusing to seed: APP_ENV must be 'local'.\n");
    exit(1);
}

$team = [
    ['Rugilė', 'savanoryste@22bendrabutis.lt', 'full_time'],
    ['Ugnė', 'jd@22bendrabutis.lt', 'part_time_4h'],
    ['Neringa', 'jaunimui@22bendrabutis.lt', 'part_time_4h'],
    ['Jonas', 'youth@22bendrabutis.lt', 'part_time_2h'],
];
$pdo = db();
$types = appSettings()['employment_types'];
foreach ($team as [$name, $email, $type]) {
    if (fetchRow('SELECT id FROM users WHERE email = ?', [$email])) {
        fwrite(STDOUT, "skip  $email (exists)\n");
        continue;
    }
    $password = 'Dev-' . bin2hex(random_bytes(6)) . '!A';
    $pdo->prepare("INSERT INTO users (name, email, password, role, status) VALUES (?, ?, ?, 'employee', 'active')")
        ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO employees (user_id, employment_type) VALUES (?, ?)')->execute([$id, $type]);
    $pdo->prepare('INSERT INTO employee_schedules (user_id, daily_target_minutes, working_days, effective_from) VALUES (?, ?, ?, ?)')
        ->execute([$id, $types[$type]['minutes'], '[1,2,3,4,5]', date('Y-01-01')]);
    fwrite(STDOUT, "added $email  password: $password\n");
}
foreach ([(int)date('Y'), (int)date('Y') + 1] as $year) {
    fwrite(STDOUT, "public holidays $year: " . LithuanianHolidays::load($pdo, $year) . " added\n");
}
