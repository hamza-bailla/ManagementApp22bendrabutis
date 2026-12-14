<?php

declare(strict_types=1);

/**
 * Counts attempts per key in the rate_limits table (fixed window).
 * Keys are hashed, so no e-mail address or IP is stored in clear text.
 */
final class RateLimiter
{
    /** True when the key has already used all its attempts in the current window. */
    public static function tooMany(string $name, string $key): bool
    {
        [$max] = appSettings()['rate_limits'][$name];
        $row = fetchRow('SELECT attempts, reset_at FROM rate_limits WHERE key_hash = ?', [self::hash($name, $key)]);
        if (!$row || $row['reset_at'] <= date('Y-m-d H:i:s')) {
            return false;
        }
        return (int)$row['attempts'] >= $max;
    }

    /** Count one attempt. */
    public static function hit(string $name, string $key): void
    {
        [, $window] = appSettings()['rate_limits'][$name];
        $now = date('Y-m-d H:i:s');
        $resetAt = date('Y-m-d H:i:s', time() + $window);
        db()->prepare('INSERT INTO rate_limits (key_hash, attempts, reset_at) VALUES (?, 1, ?)
            ON DUPLICATE KEY UPDATE
              attempts = IF(reset_at <= ?, 1, attempts + 1),
              reset_at = IF(reset_at <= ?, VALUES(reset_at), reset_at)')
            ->execute([self::hash($name, $key), $resetAt, $now, $now]);
    }

    public static function clear(string $name, string $key): void
    {
        db()->prepare('DELETE FROM rate_limits WHERE key_hash = ?')->execute([self::hash($name, $key)]);
    }

    private static function hash(string $name, string $key): string
    {
        return hash('sha256', $name . '|' . mb_strtolower($key));
    }
}
