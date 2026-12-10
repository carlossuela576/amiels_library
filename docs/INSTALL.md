# Installation and Operations Guide

## 1. Requirements

* PHP **8.2 or newer**, from the command line. XAMPP's `C:\xampp\php\php.exe` works. Required extensions: `pdo_mysql`, `mbstring`, `gd`, `openssl`, `fileinfo`. `curl` is needed only for the HTTP tests.
* MySQL 8+ or MariaDB 10.4+. XAMPP's MySQL works.
* A modern browser. No internet connection is required, because every CSS/JS library is in `public/assets/vendor`.

## 2. Install (development / single PC)

1. Start **MySQL** from the XAMPP Control Panel. You do not need Apache.
2. Open a terminal in the project folder.
3. Run the installer:

   ```powershell
   php bin/install.php            # production-like: base data + sample catalogue only
   php bin/install.php --demo     # also sample students and transactions
   ```

   The installer:

   * creates `.env` from `.env.example` and generates `APP_KEY`;
   * creates the database (default `amiels_library`) and runs `database/migrations`;
   * loads the base data: settings, circulation rules, categories, collection types, holidays, appointment services, CMS pages and a sample catalogue;
   * **asks you for the first administrator's** name, e-mail, username and password. Nothing is pre-set.

   If MySQL has a password or runs on another host or port, edit the `DB_*` values in `.env` first.

   To run it non-interactively, use:

   ```
   php bin/install.php --admin-username=admin --admin-email=you@school.edu --admin-password=... --admin-first=First --admin-last=Last
   ```

   To wipe the database and start over, use `--fresh` (you will be asked to confirm; add `--yes` to skip the prompt).
4. Start the web server:

   ```powershell
   php -S localhost:8000 -t public public/router.php
   ```

   Open <http://localhost:8000>. Only the `public/` folder is served. `.env`, `storage/`, `app/` and `database/` cannot be reached from the browser.

## 3. Scheduled jobs (required)

`php bin/cron.php` runs these jobs:

* mark overdue loans and accrue fines;
* send due-soon and overdue reminders;
* expire uncollected requests and holds, and pass the copies on;
* send appointment reminders and mark no-shows;
* send the daily staff digest;
* purge expired tokens;
* make the optional automatic backup.

Every job is **idempotent**: running it twice does not create duplicate fines or notifications. Each run is recorded and shown under *Admin → System*, where an administrator can also run the jobs manually.

**Windows Task Scheduler.** Create a task that runs every 15 minutes:

* Program: `C:\xampp\php\php.exe`
* Arguments: `bin\cron.php`
* Start in: `C:\path\to\amiels_library`

The same thing from an elevated prompt:

```
schtasks /Create /SC MINUTE /MO 15 /TN "AmielsLibraryCron" /TR "C:\xampp\php\php.exe C:\path\to\amiels_library\bin\cron.php"
```

**Linux cron:**

```
*/15 * * * * cd /var/www/amiels_library && php bin/cron.php >> storage/logs/cron.log 2>&1
```

To run only some of the jobs: `php bin/cron.php overdues holds`.

## 4. E-mail

`MAIL_DRIVER=log` (the default) writes every outgoing e-mail to `storage/mail/` as a file. Use it for offline testing.

For real delivery, set `MAIL_DRIVER=smtp` and fill in `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION` (`tls` or `ssl`), `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_*`. In-app notifications work either way.

## 5. Backups

* **From the UI:** *Admin → System → Backups*. Administrators only. Files are written to `storage/backups/`, which is outside the web root. Restoring requires the administrator's password and typing `RESTORE`.
* **From the CLI:** `php bin/backup.php`.
* **Automatic:** enable *Automatic daily backup* in Settings. The cron job then makes one backup per day and keeps the number set in *Backup retention*.
* Also back up `public/uploads/covers/` (book covers) and `.env`.

## 6. Command reference

| Command | Purpose |
|---|---|
| `php bin/install.php [--demo] [--fresh] [--yes]` | install or reinstall |
| `php bin/migrate.php` | apply new migrations (upgrades) |
| `php bin/create-admin.php --username=… --email=… --first=… --last=…` | add an administrator (recovery) |
| `php bin/cron.php [jobs…]` | scheduled jobs |
| `php bin/backup.php` | database backup |
| `php tests/run.php [--no-http]` | test suite (uses a separate `<DB>_test` database) |

## 7. Production checklist

The PHP built-in server is meant for development and a small intranet. For wider use:

1. **Web server.** Serve the project with Apache or Nginx + PHP-FPM, with the **document root set to `public/`**. All requests that are not static files go to `public/index.php`.

   * Apache (`public/.htaccess`):

     ```
     RewriteEngine On
     RewriteCond %{REQUEST_FILENAME} !-f
     RewriteRule ^ index.php [L]
     ```

   * Nginx: `try_files $uri /index.php?$query_string;`

   Deny execution of PHP inside `public/uploads/`.
2. **HTTPS.** Use HTTPS and set `SESSION_SECURE_COOKIE=true` and `APP_URL=https://…`.
3. **Environment.** `APP_ENV=production` and `APP_DEBUG=false`. Errors then go to `storage/logs/` and are never shown to users.
4. **Database account.** Create a dedicated MySQL user that has rights only on the library database. Do not use `root` with an empty password.
5. **Permissions.** Only `storage/` and `public/uploads/` should be writable by the web server user.
6. **Operations.** Configure SMTP, schedule cron and backups, and copy backups off the server regularly.
