# 22 Bendra Būtis · Working Hours

A staff-only app for working hours, targets, tasks, events and the budget. It is plain PHP with HTML, CSS and JavaScript, so it runs on Hostinger shared hosting without Composer, Node.js or a build step. The business rules are in [SPEC.md](SPEC.md).

## Requirements

- PHP 8.1 or newer, with `pdo_mysql`, `mbstring` and `zlib`. `gd` is optional: photos are resized in the browser.
- MySQL 8 or MariaDB 10.4+
- A web server whose document root is `public/` (Apache uses `public/.htaccess`)

## Folder layout

| Path | Contents |
|------|----------|
| `public/` | The only web-visible folder: `index.php` (all requests), `assets/`, `.htaccess`, `robots.txt` |
| `app/settings.php` | Business settings: status thresholds, employment types, the 7-day edit window, session timeout, rate limits |
| `app/` | `bootstrap.php`, `config.php` (.env, database), `helpers.php`, `i18n.php`, `TimesheetCalculator.php` (target, status and performance calculation), `TimeEntryService.php` (time entry validation and saving), `LithuanianHolidays.php`, `RateLimiter.php`, `Mailer.php` (SMTP), `Xlsx.php` |
| `app/actions/` | Form handlers (`auth.php`, `employee.php`, `admin.php`, `budget-actions.php`) |
| `app/views/` | Pages; the admin sections are in `app/views/admin/` |
| `app/lang/lt.php` | Lithuanian translations. English is the source text. |
| `app/cron.php` | Scheduled jobs (reminders, holidays, cleanup) |
| `database/` | `schema.sql` (new install) and `upgrade_*.sql` (existing installs) |
| `storage/` | Private files: `avatars/`, `logs/`. Never web-visible. |
| `tests/` | Automated tests (`php tests/run.php`) |

## Local setup (XAMPP)

1. Create the database `management_app` (utf8mb4) in phpMyAdmin and import `database/schema.sql`.
2. Copy `.env.example` to `.env` and fill it in. Keep `MAIL_DRIVER=log` locally: e-mails are then written to `storage/logs/mail.log`.
3. Create the first administrator: `C:\xampp\php\php.exe app\create-admin.php`
4. Optional demo data: `C:\xampp\php\php.exe app\seed-dev.php`. It works only when `APP_ENV=local` and prints random passwords.
5. Start the app: `C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public public/router.php`
6. Open http://127.0.0.1:8000

If an administrator is locked out, run `php app/reset-admin-password.php` on the server. It also signs out all of that admin's sessions.

## Upgrading an existing database

First back up the database (see [docs/BACKUP_RESTORE.md](docs/BACKUP_RESTORE.md)). Then import the upgrade files you have not imported yet, in this order:

1. `upgrade_admin_invites.sql`
2. `upgrade_profile.sql`
3. `upgrade_holiday_packs.sql`
4. `upgrade_budget_management.sql`
5. `upgrade_2026_12_fixes.sql`

Import each file once. The last one does the following:
- links time entries to work locations, events and the last editor;
- adds `session_version`;
- adds the password-reset, rate-limit and reminder tables;
- keeps existing free-text locations as inactive locations.

## Language

Lithuanian is the default. Each user chooses Lithuanian or English in **My profile**. On the sign-in pages, `?lang=en` / `?lang=lt` switches the language. All interface text goes through `t('English text')`, and its Lithuanian version is in `app/lang/lt.php`. Add new texts there too.

## Scheduled jobs

Run `app/cron.php` every 15 minutes. It does three things:
- sends the daily reminder after `REMINDER_TIME` to employees with a target today and no entry;
- preloads Lithuanian public holidays for this year and next year;
- removes expired tokens and rate-limit rows.

See [docs/DEPLOY_HOSTINGER.md](docs/DEPLOY_HOSTINGER.md).

## Tests

```cmd
C:\xampp\php\php.exe tests\run.php          :: unit + integration (MySQL must be running)
C:\xampp\php\php.exe tests\run.php --unit   :: calculation and helper tests only, no database
```

The integration tests create and drop **only** the separate database `management_app_test`. They start a temporary server on port 8765 and test over HTTP. Covered areas:
- permissions: employee vs admin, other users' IDs;
- CSRF, rate limiting and the edit window;
- validation;
- admin corrections and the activity log;
- schedule versions, holidays and absences;
- exports matching the report;
- avatars and passwords;
- invitations and deactivation;
- the reminder job.

## Main rules (summary)

- **Employee identity:** the employee is always taken from the session, never from a form field.
- **Time entries:** one entry per employee per day. The server calculates the minutes. Employees can add or edit only the last 7 days (`employee_edit_window_days`) and never future dates.
- **Targets:**
  - The daily target comes from the schedule version valid on that date. Each version has weekdays and minutes per day.
  - No target on weekends (unless scheduled), on holidays, or on full-day absences. A partial absence reduces the target.
  - A changed schedule takes effect from its start date. Earlier months are not changed.
- **Status:** ≥ 100% GOOD JOB, ≥ 80% INSUFFICIENT, < 80% NOT GOOD, no entry NOT REGISTERED. Future days have no status.
- **Admin changes:** every admin change is in the activity log, with the old and new values.

Before going live, complete [docs/SECURITY_CHECKLIST.md](docs/SECURITY_CHECKLIST.md).
