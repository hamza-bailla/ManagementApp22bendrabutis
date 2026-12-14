# Database and file backup / restore

The application stores staff records in MySQL and profile photos in `storage/avatars/`. Keep backups encrypted and outside the web root. A backup stored only on the same Hostinger account is not an off-server backup.

## Daily backup

Use Hostinger's database backup feature if it supports daily retention and off-server downloads. Otherwise, run a daily dump over SSH and transfer the result to an encrypted storage location you control.

Create a MySQL client options file outside `public_html`, readable only by your account, and put the database host, username, and password in it:

```ini
[client]
host=YOUR_DATABASE_HOST
user=YOUR_DATABASE_USER
password=YOUR_DATABASE_PASSWORD
```

Then make a dated compressed dump (replace the placeholder database name):

```sh
mkdir -p "$HOME/private-backups"
mysqldump --defaults-extra-file="$HOME/.my.cnf" --single-transaction --quick YOUR_DATABASE_NAME | gzip > "$HOME/private-backups/management-app-$(date +%F).sql.gz"
```

Download the dump to encrypted off-server storage each day. Also back up `storage/avatars/` securely. `storage/logs/` does not need a backup. Keep `.env` separately in an encrypted password or secrets manager; do not put it in a public or shared backup folder. Retain only the period approved by the organisation's data-retention policy.

## Restore procedure

1. Tell staff the app will be unavailable during the restore. Keep a copy of the current database and files before changing anything.
2. Restore the backup into a temporary database first, using Hostinger's database tools or phpMyAdmin. Confirm that tables and representative records are present.
3. To restore into the live database, select the intended database in phpMyAdmin and import the chosen `.sql` dump. A restore replaces table contents, so verify the database name and backup date before importing.
4. Restore `storage/avatars/` from the matching backup, preserving the per-user filenames and private directory permissions.
5. Check that an administrator can sign in, an employee timesheet and monthly report load, and profile photos display. Record the restore date and source backup without recording staff personal data.

## Restore drill

At least quarterly, restore the latest backup to a temporary database and temporary copy of avatar storage. Confirm the app can read the restored records, then remove the temporary copy using the hosting control panel. Record the date, duration, and any missing data.
