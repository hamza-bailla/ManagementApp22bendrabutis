# Deploying to Hostinger

These steps assume a Hostinger plan with SSH access (Premium/Business or higher) and a subdomain, for example `hours.22bendrabutis.lt`.

## 1. Folder layout

Upload the project **next to** `public_html`, not inside it. Only `public/` may be reachable from the web:

```
/home/USER/
├── management-app/          ← the whole project (app/, database/, storage/, .env, …)
│   └── public/              ← document root of the subdomain
└── public_html/             ← main website (not touched)
```

In hPanel go to **Domains → Subdomains**. Create the subdomain and set its document root to `management-app/public`. If the panel only allows folders inside `public_html`, put the project in `public_html/../management-app` over SSH. Then replace the subdomain folder with a symlink to `management-app/public`. Never upload `app/`, `.env` or `storage/` into a web-visible folder.

## 2. Upload

Upload the files with SFTP, or with `git pull` once the project is in a repository. Do **not** upload any of these:
- `.env`
- `tests/`
- `storage/avatars/*`
- `storage/logs/*`
- local backups

The `storage/` folder and its `.htaccess` must exist and be writable by PHP:

```sh
cd ~/management-app
mkdir -p storage/avatars storage/logs
chmod 700 storage storage/avatars storage/logs
```

## 3. PHP and HTTPS

- In **Advanced → PHP Configuration**, select PHP 8.1 or newer and enable `pdo_mysql`, `mbstring` and `zlib`.
- In **Security → SSL**, install the free SSL certificate for the subdomain. `public/.htaccess` then redirects HTTP to HTTPS.

## 4. Database

1. In **Databases → MySQL Databases**, create a database and a user for this app only.
2. For a **new** install: in phpMyAdmin, select the database and import `database/schema.sql`.
3. For an **existing** install: back up the database first, then import the missing `upgrade_*.sql` files in the order listed in the README.

## 5. `.env`

Create `~/management-app/.env` from `.env.example`. Set:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://hours.22bendrabutis.lt
DB_HOST=localhost
DB_DATABASE=…   DB_USERNAME=…   DB_PASSWORD=…
MAIL_DRIVER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_ENCRYPTION=ssl
MAIL_USERNAME=no-reply@22bendrabutis.lt
MAIL_PASSWORD=…
MAIL_FROM_ADDRESS=no-reply@22bendrabutis.lt
```

Then lock it: `chmod 600 .env`. Never commit it or send it by e-mail.

## 6. E-mail delivery

The app sends these e-mails:
- invitations;
- password resets;
- daily reminders.

Create the mailbox (for example `no-reply@…`) in **Emails**.

If the domain's DNS is managed elsewhere, add Hostinger's **SPF**, **DKIM** and **DMARC** records. They are shown in hPanel under Emails → DNS settings. Without them, messages go to spam.

To test the setup, invite yourself, or use "Forgot password" with your own address.

## 7. First administrator

```sh
cd ~/management-app
php app/create-admin.php
```

## 8. Cron job

In **Advanced → Cron Jobs**, add a job every 15 minutes:

```
*/15 * * * *  /usr/bin/php /home/USER/management-app/app/cron.php >> /home/USER/management-app/storage/logs/cron.log 2>&1
```

Check the PHP path with `which php`. The job does three things:
- sends the reminder after `REMINDER_TIME` (default 16:00 Vilnius time, set `off` to disable);
- loads next year's Lithuanian public holidays;
- cleans old tokens.

## 9. Before staff use it

Go through [SECURITY_CHECKLIST.md](SECURITY_CHECKLIST.md) and set up backups as in [BACKUP_RESTORE.md](BACKUP_RESTORE.md).

## Updating later

1. Back up the database and `storage/avatars/`.
2. Upload the changed files. Keep `.env` and `storage/`.
3. Import any new `database/upgrade_*.sql` file once.
4. Open the app and check sign-in, a timesheet and a report.

CSS and JS links carry the file's modification time, so browsers load the new versions automatically.
