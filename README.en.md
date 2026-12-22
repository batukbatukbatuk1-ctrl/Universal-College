# Universal College Attendance Management System

A PHP 8.3+ application for administrators, teachers and academic managers. Mongolian is the default language. English is available before and after sign-in. [Монгол заавар](README.md)

## Install locally

Open the repository root in VS Code. Install PHP 8.3 or newer, Composer 2 and MySQL 8. Enable PDO MySQL, mbstring, OpenSSL, curl, GD, ZIP, fileinfo, sodium and the XML extensions. Use `php --ini` to identify the CLI configuration file. Ensure the web server loads the same extensions. On Windows, configure the trusted CA bundle for PHP curl and OpenSSL.

```powershell
Copy-Item .env.example .env
composer install
composer check-platform-reqs
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Store the generated value as APP_KEY and keep a separate private recovery copy. Set DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD to your database credentials. Create an empty utf8mb4 database and a dedicated user with privileges limited to that database. The installer needs schema creation and trigger privileges. Remove DDL privileges from the web account after installation. The SQL example is in the Mongolian guide.

```sh
php database/install.php
php database/seeders/admin.php admin@example.edu collegeadmin
php -S 127.0.0.1:8080 -t public
```

Replace the example address with the approved school administrator's email. Save the generated initial password privately. Visit the [local portal](http://127.0.0.1:8080). Create the academic year, semester and periods, followed by groups, subjects, staff, students and teaching assignments. Other activated staff can use the password reset flow to establish their first password through their verified school mailbox.

### VS Code and XAMPP

Set VS Code's `php.validate.executablePath` to the PHP CLI used by the project. Check `php -v` before using XAMPP. Point an Apache virtual host's DocumentRoot and Directory to the absolute project `public` directory and set `Options -Indexes`. Keep the project root outside htdocs. Configure a separate MySQL 8 server if your XAMPP distribution includes MariaDB.

### Configuration

| Variables | Meaning |
|---|---|
| APP_NAME, APP_URL | College name and canonical origin, including scheme. Use HTTPS in production. |
| APP_ENV, APP_DEBUG | local, test or production environment. Keep debugging disabled on hosted systems. HTTP errors show generic localized messages. |
| APP_KEY | Base64-encoded 32-byte backup key. Keep the associated key for each backup generation. |
| APP_LOCALE, APP_TIMEZONE | Initial language and timezone, normally mn and Asia/Ulaanbaatar. |
| DB_HOST, DB_PORT, DB_DATABASE | Database host, TCP port and database name. |
| DB_USERNAME, DB_PASSWORD | Database account and password. |
| GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, GOOGLE_REDIRECT_URI | Google web application client credentials and exact callback URI. |
| MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD | Transactional SMTP host, 587 for STARTTLS or 465 for SMTPS, authorized username and credential. |
| MAIL_FROM_ADDRESS, MAIL_FROM_NAME | Verified sender identity. |
| MYSQLDUMP_PATH | Optional absolute path to mysqldump. |

### Google and email

Create a project in Google Cloud Console. Configure the branding and audience in Google Auth Platform, add test users during testing, and create a **Web application** client. Copy its client ID and secret into the server environment. Register the exact production callback, for example `https://school.example/?p=callback`, and separately register the loopback callback used during development. [Google OpenID Connect setup](https://developers.google.com/identity/openid-connect/openid-connect)

Enable Google login in Settings. Activate the staff account and approve its Google email in Users. The user first signs in with a password, opens My profile, verifies the password and selects the approved Google account. Subsequent sign-ins require the same linked Google subject and an active, approved account. The client requests the openid and email scopes.

Configure a transactional mail account or an authorized Gmail SMTP credential. Test a password reset with a staff test mailbox. Enable email announcements in Settings after verifying delivery. Announcement emails direct staff to the portal. The announcement text, medical information and student registers stay inside the authenticated portal.

Schedule `php database/notifications.php` every five minutes with cron or Windows Task Scheduler to send queued announcements and generate a daily reminder for teachers with incomplete registers. Reset emails are sent immediately. Administrators can also set a staff member’s initial password in Users.

## Attendance and reporting

Open a lesson by assignment, date and period. The application snapshots the active roster and starts each student as unrecorded. Reopening the same register preserves it. A roster page holds up to 40 students. The whole-class present action affects every row in the lesson, including rows outside the current filter. A finalized register requires a reason for changes. Teacher edits can also be disabled in Settings. A stale save returns a conflict and requires reloading the register.

**Attendance rate** equals 100 × (present + late) / (present + late + absent). Excused, sick and unrecorded entries are excluded from this denominator. An empty denominator displays a dash. Completion equals recorded rows divided by roster rows. Counts are per student per lesson. Incomplete reporting covers registers that have been opened. Reports support custom ranges, calendar days, weeks, months and semester dates.

Download a workbook template on the Excel import page, enter up to 500 data rows and supply the existing group ID for each student. Review the preview and correct numbered errors before confirming. Each import commits as one transaction. Attendance exports inherit the selected filters. Narrow the date range for PDF reports exceeding 2,000 rows or spreadsheets exceeding 20,000 rows.

## Hosting, GitHub and discovery

Serve only `public/` using Apache or Nginx with PHP-FPM. Configure the domain DNS, TLS certificate, HTTPS redirect, production APP_ENV and APP_URL. When using a trusted reverse proxy, configure HTTPS detection in the web server. Disable PHP display_errors and enable private error logging. Exclude query strings from request logs on callback and reset routes. Restrict database network access to the application host. Grant access only to required tables and operations. Protect the storage directory and user-uploaded logo destination with appropriate operating-system permissions.

Create the school's private GitHub repository when authorized. Review `git status --ignored`, commit the source, configure its origin and push main. Commands are in the Mongolian guide. The included workflow installs dependencies and runs checks against MySQL 8.4. The installer generates the sitemap for APP_URL. Verify domain ownership with Google Search Console and submit /sitemap.xml. Regenerate the sitemap entry after domain changes.

## Backups and recovery

Settings → Backup history creates authenticated encrypted data dumps outside the web root. Install mysqldump, configure MYSQLDUMP_PATH if needed and allow the web process to write to storage/backups. Keep off-host private copies of the encrypted backup, its key, schema version, logo and configuration.

For recovery, create an isolated database with the matching schema and **empty tables**, including empty reference tables. A matching schema-only dump from `mysqldump --no-data` is suitable. Run `php database/recover.php backup.ucbak private-output.sql` in a private directory using the matching APP_KEY. Import that verified SQL into the isolated database with the MySQL client. Compare user counts, assignments, attendance and audit records, test a staff sign-in, and obtain school approval before switching the application to the restored database.

## Tests

Run `composer test`. For integration tests, create a fresh disposable database ending in `_test`, set APP_ENV=test, set the database variables, and leave SMTP unconfigured. Install the schema, load `tests/fixtures.sql` using the MySQL client, then run `php tests/integration.php`. The fixture creates 10,000 fictional students, 1,000 groups and 100 teachers. Run `php tests/oidc.php` for signed token fixtures and `node tests/race.mjs` for a two-process save collision. The CI workflow also provisions disposable credentials, starts a loopback test server and runs `tests/web.mjs` through the public entry point. Live Google, SMTP delivery, HTTPS deployment and encrypted backup recovery require acceptance tests on the school's configured infrastructure.
