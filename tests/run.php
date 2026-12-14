<?php

declare(strict_types=1);

/*
 * Test runner:   php tests/run.php            (unit + integration)
 *                php tests/run.php --unit     (unit tests only, no database needed)
 *
 * Integration tests create a SEPARATE database "management_app_test" (dropped and re-created on every
 * run), start PHP's built-in web server on port 8765 and drive the app over HTTP.
 * Your real database is never touched. MySQL must be running.
 */

const TEST_DB = 'management_app_test';
const TEST_PORT = 8765;

$root = dirname(__DIR__);
$mailLog = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bb-test-mail-' . getmypid() . '.log';
$testEnv = [
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'true',
    'APP_URL' => 'http://127.0.0.1:' . TEST_PORT,
    'DB_DATABASE' => TEST_DB,
    'MAIL_DRIVER' => 'log',
    'MAIL_LOG_FILE' => $mailLog,
    'REMINDER_TIME' => 'off',
];
foreach ($testEnv as $key => $value) {
    putenv("$key=$value");
}

require $root . '/app/bootstrap.php';
require $root . '/app/views/layout.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/Browser.php';

require __DIR__ . '/unit/TimesheetCalculatorTest.php';
require __DIR__ . '/unit/HelpersTest.php';

if (!in_array('--unit', $argv, true)) {
    section('Integration setup');
    try {
        $server = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306')), env('DB_USERNAME', 'root'), env('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException $e) {
        echo "  SKIPPED integration tests: MySQL is not reachable ({$e->getMessage()})\n";
        $server = null;
    }

    if ($server) {
        // Safety: only ever drop the dedicated test database.
        assert(str_ends_with(TEST_DB, '_test'));
        $server->exec('DROP DATABASE IF EXISTS `' . TEST_DB . '`');
        $server->exec('CREATE DATABASE `' . TEST_DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = db();
        foreach (array_filter(array_map('trim', explode(";\n", str_replace("\r\n", "\n", (string)file_get_contents($root . '/database/schema.sql'))))) as $statement) {
            if (preg_replace('/^(--.*\n?)+/m', '', $statement) !== '') {
                $pdo->exec($statement);
            }
        }

        // Seed: one admin, two employees (8 h Mon–Fri since 2020), one task each.
        $addUser = static function (string $name, string $email, string $password, string $role) use ($pdo): int {
            $pdo->prepare("INSERT INTO users (name, email, password, role, status) VALUES (?, ?, ?, ?, 'active')")->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            $id = (int)$pdo->lastInsertId();
            if ($role === 'employee') {
                $pdo->prepare("INSERT INTO employees (user_id, employment_type) VALUES (?, 'full_time')")->execute([$id]);
                $pdo->prepare("INSERT INTO employee_schedules (user_id, daily_target_minutes, working_days, effective_from) VALUES (?, 480, '[1,2,3,4,5]', '2020-01-01')")->execute([$id]);
            }
            return $id;
        };
        $ids = [
            'admin' => $addUser('Admin Test', 'admin@test.lt', 'Admin-Password-2026!', 'admin'),
            'anna' => $addUser('Anna Test', 'anna@test.lt', 'Employee-Pass-2026!', 'employee'),
            'ben' => $addUser('Ben Test', 'ben@test.lt', 'Employee-Pass-2026!', 'employee'),
        ];
        foreach (['anna' => 'Anna task', 'ben' => 'Ben secret task'] as $who => $title) {
            $pdo->prepare('INSERT INTO tasks (title, created_by) VALUES (?, ?)')->execute([$title, $ids['admin']]);
            $pdo->prepare('INSERT INTO task_assignments (task_id, user_id) VALUES (?, ?)')->execute([(int)$pdo->lastInsertId(), $ids[$who]]);
        }
        echo "  test database ready\n";

        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=' . E_ALL, '-S', '127.0.0.1:' . TEST_PORT, '-t', $root . '/public', $root . '/public/router.php'],
            [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . '/bb-test-server.log', 'w'], 2 => ['file', sys_get_temp_dir() . '/bb-test-server.log', 'a']],
            $pipes, $root, array_merge(getenv(), $testEnv)
        );
        $base = 'http://127.0.0.1:' . TEST_PORT;
        for ($i = 0; $i < 50 && @file_get_contents($base . '/robots.txt') === false; $i++) {
            usleep(100000);
        }
        echo "  web server started on $base\n";
        try {
            require __DIR__ . '/integration/HttpTest.php';
        } finally {
            proc_terminate($process);
            proc_close($process);
            @unlink($mailLog);
        }
    }
}

$failed = count(TestRun::$failed);
echo "\n" . TestRun::$passed . ' passed, ' . $failed . " failed\n";
if ($failed) {
    echo 'Failed: ' . implode(' | ', TestRun::$failed) . "\n";
}
exit($failed ? 1 : 0);
