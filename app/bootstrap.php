<?php

declare(strict_types=1);

/*
 * Loads everything the app needs. Used by public/index.php, the CLI scripts and the tests.
 * It does NOT start the session; public/index.php does that (CLI scripts have no session).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/TimesheetCalculator.php';
require_once __DIR__ . '/TimeEntryService.php';
require_once __DIR__ . '/LithuanianHolidays.php';
require_once __DIR__ . '/RateLimiter.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/Xlsx.php';
