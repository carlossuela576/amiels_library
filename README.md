# Amiel's Library: Library Management System

A web-based library management system for a school or institutional library, written in **native PHP 8.2+ and MySQL/MariaDB**. It uses no framework and no Composer. The front-end libraries are bundled in the project, so the system also works on an offline intranet.

There are two roles:

* **Students/Borrowers** search the catalogue, request and renew books, join hold queues, book appointments, and view their fines and receipts.
* **Librarians/Administrators** manage students, the catalogue (down to individual copies), circulation, holds, appointments, fines and payments, reports, content, settings, backups and the audit trail.

Every number, chart and report is computed live from the database. The demo data comes from the installer and goes through the same services the UI uses; nothing is hard-coded.

## Quick start (Windows + XAMPP)

```powershell
# 1. Start MySQL from the XAMPP Control Panel (Apache is NOT needed).
# 2. Install: creates .env, the database, tables, base data, and asks for the first administrator.
php bin/install.php --demo
# 3. Run the app
php -S localhost:8000 -t public public/router.php
# 4. Open http://localhost:8000
```

You choose the administrator's username and password during installation; there is no default password. `--demo` also creates six sample students with sample loans, holds, fines and appointments. Their generated passwords are printed **once** at the end of the install.

Schedule `php bin/cron.php` to run every 15 minutes. It handles overdue checks, fine accrual, reminders, expiries and the daily digest. See [docs/INSTALL.md](docs/INSTALL.md).

## Features

| Area | Highlights |
|---|---|
| Accounts | Self-registration (student role only), optional e-mail verification and admin approval, password reset, remember-me, login lockout, profiles, notification preferences |
| Catalogue | Titles with authors, subjects, tags, covers and ISBN check; physical copies with accession numbers, barcodes (Code 128), condition, location and status history; CSV import/export; printable barcode labels |
| Inventory | Copy status rules (no invalid jumps), stocktaking sessions with scanning, missing/found tracking |
| Circulation | Request → approve → ready → checkout flow, walk-in desk checkout, returns with damage/lost handling, renewals with limits and staff override, PDF receipts |
| Rules | A circulation-rule matrix (borrower category × collection type) sets loan days, item limits, renewals, fine rates, grace periods and caps. Due dates skip holidays and closed days |
| Holds | FIFO queue, one copy captured per hold, pickup deadlines, automatic hand-off to the next person in line |
| Appointments | Services, resources (exclusive or shared capacity), weekly schedules, blackouts, conflict-free booking, reschedule/cancel, no-show tracking, calendar view |
| Fines | Overdue accrual (no duplicates), lost/damage charges, partial payments, receipts, waivers with reason, disputes, payment reversal |
| Reports | 34 reports, filterable, exported to CSV / Excel / PDF / print, with optional masking of personal data |
| Admin | Dashboard charts, CMS (announcements, pages, FAQ), settings, holidays, audit log, activity log, system health, scheduled jobs, backup and restore |

## Documentation

* [docs/INSTALL.md](docs/INSTALL.md): installation, scheduling, production hardening
* [docs/ANALYSIS.md](docs/ANALYSIS.md): research (Koha, Evergreen, SLiMS), feature tiers, assumptions, deferred items
* [docs/ERD.md](docs/ERD.md): database design and entity-relationship diagram
* [docs/USER_MANUAL.md](docs/USER_MANUAL.md): guide for students
* [docs/ADMIN_MANUAL.md](docs/ADMIN_MANUAL.md): guide for librarians and administrators
* [docs/TESTING.md](docs/TESTING.md): the test plan with expected and actual results

## Project layout

```
app/Core          framework: router, request/response, DB (PDO), session, CSRF, auth, validator, mailer, PDF, barcode…
app/Services      business rules (circulation, holds, fines, payments, appointments, reports, backups…)
app/Controllers   Site/ (public + auth), Student/, Admin/
app/Views         PHP templates (all output escaped)
config/           app.php, routes.php
database/         migrations/*.sql, seeds/
bin/              install, migrate, create-admin, cron, backup
lib/fpdf          FPDF 1.86 (PDF output)
public/           the ONLY web-served folder: index.php, router.php, assets, uploads/covers
storage/          logs, backups, mail (log driver), not web-accessible
tests/            php tests/run.php
```

## Tests

```powershell
php tests/run.php            # all tests (creates and uses a separate *_test database)
php tests/run.php --no-http  # service-level tests only
```

The latest run: **49/49 tests passed**. These cover all 28 acceptance scenarios plus security, concurrency and edge cases. See [docs/TESTING.md](docs/TESTING.md).
