<?php

declare(strict_types=1);

/** Read KEY=value lines from .env into the environment (real environment variables win). */
function loadAppEnv(string $path): void
{
    if (!is_file($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim(preg_replace('/^\xEF\xBB\xBF/', '', $line)); // ignore a UTF-8 BOM added by Windows editors
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim(trim($value), "\"'");
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
        }
    }
}

/** Environment value with a default. */
function env(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value === false || $value === '' ? $default : $value;
}

loadAppEnv(dirname(__DIR__) . '/.env');

date_default_timezone_set(env('APP_TIMEZONE', 'Europe/Vilnius'));

if (env('APP_DEBUG', 'false') !== 'true') {
    ini_set('display_errors', '0');
}

function appSettings(): array
{
    static $settings = null;
    return $settings ??= require __DIR__ . '/settings.php';
}

function appUrl(): string
{
    return rtrim(env('APP_URL', 'http://127.0.0.1:8000'), '/');
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306'), env('DB_DATABASE', 'management_app'));
    $pdo = new PDO($dsn, env('DB_USERNAME', 'root'), env('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Keep MySQL's NOW()/CURDATE() in the same time zone as PHP.
    $pdo->exec("SET time_zone = '" . (new DateTimeImmutable())->format('P') . "'");
    return $pdo;
}
