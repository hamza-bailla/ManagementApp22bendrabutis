<?php

declare(strict_types=1);

/** A very small test framework: test(), assertSame(), assertTrue(), assertContains(). */
final class TestRun
{
    public static int $passed = 0;
    public static array $failed = [];
}

function section(string $title): void
{
    echo "\n== $title\n";
}

function test(string $name, callable $body): void
{
    try {
        $body();
        TestRun::$passed++;
        echo "  PASS  $name\n";
    } catch (Throwable $e) {
        TestRun::$failed[] = $name;
        echo "  FAIL  $name\n        " . str_replace("\n", "\n        ", $e->getMessage()) . "\n";
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($message !== '' ? "$message: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertContains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        throw new RuntimeException(($message !== '' ? "$message: " : '') . "text not found: \"$needle\"");
    }
}

function assertNotContains(string $needle, string $haystack, string $message = ''): void
{
    if (str_contains($haystack, $needle)) {
        throw new RuntimeException(($message !== '' ? "$message: " : '') . "unexpected text found: \"$needle\"");
    }
}

function assertThrows(callable $body, string $messagePart = ''): void
{
    try {
        $body();
    } catch (Throwable $e) {
        if ($messagePart !== '' && !str_contains($e->getMessage(), $messagePart)) {
            throw new RuntimeException("exception message \"{$e->getMessage()}\" does not contain \"$messagePart\"");
        }
        return;
    }
    throw new RuntimeException('expected an exception');
}
