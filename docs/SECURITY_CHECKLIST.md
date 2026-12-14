# Hostinger pre-launch security checklist

Complete these checks before staff use the production site, and record the results. The deployment steps are in [DEPLOY_HOSTINGER.md](DEPLOY_HOSTINGER.md).

## Server and configuration

- [ ] The subdomain document root is the project's `public/` folder. `app/`, `database/`, `tests/`, `.env` and `storage/` are outside the web root.
  - Check: `https://…/.env`, `https://…/app/config.php` and `https://…/storage/` all return 404 or 403.
- [ ] `.env` has `APP_ENV=production`, `APP_DEBUG=false` and an HTTPS `APP_URL`.
  - It uses a database user limited to this app's database.
  - Its permissions are `600`, and it is never committed or e-mailed.
- [ ] HTTPS is active and HTTP redirects to HTTPS.
  - Responses include `Strict-Transport-Security`, `X-Frame-Options: DENY` and `X-Robots-Tag: noindex, nofollow`.
  - `robots.txt` disallows crawling.
- [ ] `storage/avatars/` and `storage/logs/` are writable only by your account (`700`).
- [ ] `MAIL_DRIVER=smtp` is set, and SPF/DKIM/DMARC records exist. A test invitation and a test password reset arrive in the inbox.
- [ ] The cron job for `app/cron.php` runs, and `storage/logs/cron.log` shows no errors.

## Accounts and access

- [ ] Sign in as an employee. Admin pages, exports and the budget return 403. Only that employee's own tasks, timesheet and photo are visible.
- [ ] Sign in as an admin. All sections load.
- [ ] A deactivated employee is signed out on their next click and cannot sign in again.
- [ ] Five wrong passwords for one e-mail block further attempts for 15 minutes. The error message is the same for unknown e-mails.
- [ ] Forms submitted without a valid CSRF token fail. The session ends after 30 minutes of inactivity.
- [ ] Weak passwords are rejected (at least 12 characters, with uppercase, lowercase, a number and a symbol).
- [ ] "Log out other devices" in My profile ends the other sessions.

## Data rules

- [ ] Employees can add or edit entries only for the last 7 days and never for future dates.
- [ ] Admin corrections, deletions and every other admin change appear in the Activity log with old and new values.
- [ ] Invitation links expire after 72 hours and work once. Password-reset links expire after 60 minutes and work once.
- [ ] Logs (`storage/logs/`, Hostinger error logs) contain no passwords, tokens or personal records. `MAIL_DRIVER=log` must never be used in production, because that log contains reset links.

## Operations

- [ ] Daily off-server backups of the database and `storage/avatars/` are configured, and one restore drill is done ([BACKUP_RESTORE.md](BACKUP_RESTORE.md)).
- [ ] The app works on a phone: navigation, entry form, timesheet, reports.
- [ ] Do not copy personal records into support tickets or chats.

This checklist covers technical checks only. It does not replace a legal review of how long staff time records are kept, or of the organisation's data-protection obligations.
