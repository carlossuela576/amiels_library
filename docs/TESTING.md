# Test Plan and Results

## How to run

```powershell
php tests/run.php            # everything
php tests/run.php --no-http  # skip the web-server tests
php tests/make_testing_doc.php   # regenerate this file from the last run
```

The runner:

* creates a **separate database** (`<DB_DATABASE>_test`) and never touches live data;
* migrates and seeds it;
* **freezes the application clock** at 2026-11-09 10:00 and moves it forward between steps, so due dates, overdue days and fines are exact and repeatable;
* runs the tests in order.

The tests come in two kinds:

* **Service-level tests** call the same services the controllers use.
* **HTTP tests** start a private `php -S` server on port 8099 bound to the test database and drive it with real HTTP requests: cookies, CSRF tokens and redirects.

The race test (#25) starts **two separate PHP processes**. Each process has its own database connection, and both try to check out the same copy at the same instant.

## Test data

| Data | Values |
|---|---|
| Rules | Default rule: 7 days, 3 items, 1 renewal of 7 days, ₱5/day, 1 grace day, ₱200 cap |
| Calendar | Holidays from the base seed (e.g. 2026-11-30 Bonifacio Day); the library is closed on Sundays |
| Accounts | Students, a librarian and an administrator, all created by the test itself |

## Results

Last run: **2026-12-10T12:57:19+08:00**. **49 / 49 passed.**

All 28 required acceptance scenarios are covered (numbered 1–28). The unnumbered tests are additional edge cases.
Scenario 3 (student logs in) is checked in test 1 and in the HTTP test "1/3".

### Accounts & registration

| # | Test | Expected result | Actual |
|---|---|---|---|
| 1 | 1. A student successfully registers | Account created with role *student* (never staff/admin), e-mail normalised to lower case, password stored only as a hash, status *active*. | ✅ Pass (4 assertion(s)) |
| 2 | 2. Duplicate student registration is rejected | A second registration with the same student number, or the same e-mail in different letter case, is refused. | ✅ Pass (3 assertion(s)) |
| 3 | Password policy rejects weak passwords | Short passwords and passwords without both letters and digits are refused. | ✅ Pass (3 assertion(s)) |
| 4 | 5. An administrator can create a librarian account | Staff account created with the *staff* role (not admin) and an employee number; the action is audited. | ✅ Pass (2 assertion(s)) |
| 5 | Last active administrator cannot be deactivated | Suspending/archiving the only active administrator is refused. | ✅ Pass (2 assertion(s)) |

### Catalogue & inventory

| # | Test | Expected result | Actual |
|---|---|---|---|
| 1 | 6. An administrator adds a new book title | Title saved; ISBN normalised (hyphens removed); authors kept in order; an ISBN with a bad checksum is refused. | ✅ Pass (5 assertion(s)) |
| 2 | 7. An administrator adds multiple physical copies | Each copy gets a unique accession number and barcode, status *available*, and a status-history row. | ✅ Pass (8 assertion(s)) |
| 3 | 8. A student searches for a book | Search by title word, author, ISBN and description keyword finds the title; nonsense finds nothing; autocomplete suggests it. | ✅ Pass (6 assertion(s)) |

### Borrowing, renewals, returns

| # | Test | Expected result | Actual |
|---|---|---|---|
| 1 | 9. A student submits a borrowing request | Request saved as *pending*; a second active request for the same title is refused. | ✅ Pass (3 assertion(s)) |
| 2 | Reference items cannot be requested or checked out | Reference-collection items are refused at request and at checkout. | ✅ Pass (3 assertion(s)) |
| 3 | 10. An administrator approves a borrowing request | A specific copy is allocated and set aside, no loan is created yet, and the student is notified. | ✅ Pass (5 assertion(s)) |
| 4 | 11. A librarian checks out the physical book | Loan created with due date 2026-11-16 17:00 (7-day rule), copy *borrowed*, request *checked out*. | ✅ Pass (5 assertion(s)) |
| 5 | Due date skips holidays and closed days | A due date falling on a holiday or Sunday moves to the next open day. | ✅ Pass (2 assertion(s)) |
| 6 | 12. A student views the borrowed book and due date | Student sees exactly their own loan and its due date. | ✅ Pass (4 assertion(s)) |
| 7 | 13. A student requests a renewal | Due date extended by 7 days and recorded in renewal history; the second renewal is refused (limit 1); renewing someone else's loan is refused; a staff override requires a reason. | ✅ Pass (8 assertion(s)) |
| 8 | 14. A librarian processes a book return (on time, no fine) | Loan closed, copy back to *available*, no fine; returning it twice is refused. | ✅ Pass (6 assertion(s)) |
| 9 | 15. The system identifies an overdue book | After the due date the scheduled job marks the loan and copy *overdue* and reports it. | ✅ Pass (3 assertion(s)) |
| 10 | 16. The system calculates the applicable fine | ₱5/day: ₱30 for 6 chargeable days, ₱35 the next day; re-running the job updates the same fine (no duplicate); fine is final at return. | ✅ Pass (8 assertion(s)) |
| 11 | Fine rules: grace period and maximum cap | Within the grace period: no charge. Past grace: every late day is charged. Fines are capped at ₱200, or at the item cost when that is lower. | ✅ Pass (4 assertion(s)) |
| 12 | Lost item: replacement cost + processing fee, copy marked lost | Lost charge = ₱800 copy cost + ₱50 fee = ₱850; copy *lost*, loan closed. | ✅ Pass (3 assertion(s)) |

### Reservations (holds)

| # | Test | Expected result | Actual |
|---|---|---|---|
| 1 | 17. A student reserves an unavailable book | Hold refused while a copy is available; accepted when all copies are out; FIFO position shown; duplicate hold refused. | ✅ Pass (7 assertion(s)) |
| 2 | Renewal is refused while others are waiting | Renewal refused because another student holds the title. | ✅ Pass (2 assertion(s)) |
| 3 | 18. A librarian processes the reservation queue (FIFO, expiry, next in line) | Returned copy captured for the first hold; others cannot take it at the desk; the uncollected hold expires and the copy passes to the next student; checkout fulfils the hold; with no one waiting the copy goes back on the shelf. | ✅ Pass (11 assertion(s)) |

### Appointments

| # | Test | Expected result | Actual |
|---|---|---|---|
| 1 | 19. A student books an appointment | Slots offered only on scheduled days (none on a holiday); booking saved; booking in the past refused. | ✅ Pass (5 assertion(s)) |
| 2 | 20. The system prevents appointment conflicts | When the resource capacity is full the next booking is refused; the same student cannot double-book; full slot no longer offered. | ✅ Pass (4 assertion(s)) |

### Fines & payments

| # | Test | Expected result | Actual |
|---|---|---|---|
| 1 | 21. A librarian records a partial fine payment | ₱15 of ₱35 paid → fine *partially paid*, ₱20 owed, official receipt number and PDF; overpayment, zero payment and non-cash without reference refused; reversal re-opens the balance. | ✅ Pass (13 assertion(s)) |
| 2 | Waivers and disputes | A waiver needs a reason and reduces the balance; a disputed fine cannot be collected; an accepted dispute waives the balance. | ✅ Pass (6 assertion(s)) |

### Reports, archiving, account status

| # | Test | Expected result | Actual |
|---|---|---|---|
| 1 | 22. A librarian generates a transaction report | Report rows equal the actual loan and payment counts in the database; PDF and CSV exports contain real data; all 34 reports run with a date filter. | ✅ Pass (5 assertion(s)) |
| 2 | 23. An administrator archives a book without destroying its history | Archiving refused while a copy is out; afterwards the title is hidden from the catalogue and cannot be requested, its loan history is kept, and it can be restored. | ✅ Pass (7 assertion(s)) |
| 3 | 24. A suspended user cannot make new borrowing requests | A suspended student is refused for requests, holds and appointments; a user with transactions cannot be deleted. | ✅ Pass (7 assertion(s)) |
| 4 | Limits: borrowing limit and fine threshold block new requests | A 4th item is refused (limit 3); fines above ₱100 block borrowing. | ✅ Pass (4 assertion(s)) |
| 5 | Copy status rules: borrowed copy cannot be archived/changed by hand | Invalid manual transitions are refused by the status matrix. | ✅ Pass (3 assertion(s)) |

### Concurrency & integrity

| # | Test | Expected result | Actual |
|---|---|---|---|
| 1 | 25. Two students cannot simultaneously receive the same physical copy | Two separate PHP processes check out the same copy at the same instant: exactly one succeeds, the other gets a clear refusal. | ✅ Pass (2 assertion(s)) |
| 2 | Database constraint: a copy can never have two open loans | Inserting a second open loan for a copy directly in SQL violates the unique index. | ✅ Pass (1 assertion(s)) |
| 3 | 26. Unauthorized users cannot access sensitive records (service level) | Another student's receipt gives 404; withdrawing their dispute or cancelling their request is refused. | ✅ Pass (3 assertion(s)) |
| 4 | 27. The dashboard reflects actual transaction changes | Titles, students and borrowed counts each rise by one, collections rise by ₱25 after a payment, and the borrowed count falls back after the return. | ✅ Pass (5 assertion(s)) |
| 5 | 28. Automated processes do not duplicate fines or notifications | Second and third runs of all scheduled jobs change nothing; the overdue fine exists exactly once. | ✅ Pass (4 assertion(s)) |
| 6 | Backup can be created and restored | Backup written outside the web root; restore brings back deleted rows with data intact; path traversal in the file name is refused. | ✅ Pass (4 assertion(s)) |

### HTTP: authentication, access control and web security

| # | Test | Expected result | Actual |
|---|---|---|---|
| 1 | 1/3 (HTTP). Student registers through the form, then signs in | Form registration creates a *student* even when `role=staff&is_admin=1` is injected; login redirects to /student; session id is regenerated. | ✅ Pass (7 assertion(s)) |
| 2 | 2 (HTTP). Duplicate registration is rejected with a clear message | Redirect back to the form with an "already taken" error; user count unchanged. | ✅ Pass (4 assertion(s)) |
| 3 | 4. A student cannot access administrative pages | Every /admin page and admin POST returns 403 for a student. | ✅ Pass (9 assertion(s)) |
| 4 | Guests are redirected to sign in; librarians cannot reach administrator-only pages | Guests → /login. Librarian: 200 on staff pages, 403 on librarians/settings/rules/backups/system. Admin: 200 everywhere. | ✅ Pass (17 assertion(s)) |
| 5 | CSRF: state-changing requests without a valid token are refused | Missing or forged token → 419 and nothing saved; valid token accepted. | ✅ Pass (4 assertion(s)) |
| 6 | 26 (HTTP). Students cannot read or change other students' records (IDOR) | Another student's receipt → 404; cancelling/renewing/disputing their records has no effect. | ✅ Pass (3 assertion(s)) |
| 7 | Login throttling locks out repeated failures | After 5 failed attempts even the correct password is refused with a "too many attempts" message. | ✅ Pass (2 assertion(s)) |
| 8 | Output is escaped (XSS) and security headers are sent | Script tags entered in a profile or search are shown as text; CSP, X-Frame-Options and nosniff headers present. | ✅ Pass (6 assertion(s)) |
| 9 | Private files are not served over the web | .env, storage, config and traversal paths are not served; unknown pages give a friendly 404. | ✅ Pass (8 assertion(s)) |
| 10 | Public pages and catalogue work for guests | Home, catalogue, search, FAQ, news, CMS pages, login/register and autocomplete return 200. | ✅ Pass (11 assertion(s)) |
| 11 | 22 (HTTP). Report exports download real data | CSV (text/csv with rows), PDF (%PDF) and Excel (HTML table) downloads. | ✅ Pass (4 assertion(s)) |

## Manual checks performed

These were checked by hand against the running application on the development server:

* Every student and staff page returns 200 (or 403 where the role should be refused). All 34 reports render on screen and export to PDF.
* Staff workflows, each exercised through the UI forms:
  * approve, ready and checkout;
  * reject with a reason;
  * walk-in desk checkout, including blocked patrons;
  * renewal at the limit, then with an override;
  * damaged and lost returns;
  * a manual charge;
  * overpayment rejection;
  * payment reversal;
  * waiver;
  * dispute resolution;
  * stocktake scan, duplicate scan and close;
  * holidays and blackouts;
  * CSV import with row errors;
  * duplicate ISBN and rule checks;
  * backups.
* Student workflows:
  * request, duplicate request and reference-only refusal;
  * hold refusal while a copy is available;
  * renewal;
  * appointment booking, including refusals for past and full slots;
  * profile and password changes;
  * the records PDF;
  * IDOR attempts on other students' fines and loans.
* `php bin/cron.php` was run twice against the live database. The fine count, fine total and notification count were identical after the second run.

## Known limitations of testing

* Browser rendering was checked on desktop. The layout is responsive (Bootstrap 5), but it hasn't been tested on physical phones.
* E-mail was tested with the `log` driver (messages written to `storage/mail/`). SMTP delivery depends on the institution's mail server.
* Load and performance testing hasn't been done. The expected scale is a single school library.
