# Librarian and Administrator Guide

There are two kinds of staff account:

* **Librarians** run day-to-day operations.
* **Administrators** can do everything a librarian can, plus manage librarian accounts, settings, circulation rules, appointment service set-up, the system page and backups.

Only an administrator can create staff accounts (**Librarians → Add**). Public registration always creates student accounts.

Every staff change is recorded in the **Audit log**, which shows who did it, when, and from which IP address. Administrators also see the before/after values.

## 1. Dashboard

The dashboard shows live figures:

* today's loans and returns;
* overdue items;
* pending requests;
* ready holds;
* today's appointments;
* collections;
* outstanding fines.

Charts show the borrowing trend, copy status and popular categories. Every card links to the list behind it.

## 2. Students

**Students** lets you search and filter by status, department, category, *overdue* or *with fines*.

* **Add a student.** If you leave the password blank, the student gets an e-mail link to set their own.
* **Profile.** Each student's profile shows their loans, requests, holds, fines, payments, appointments and activity.
* **Status.** Activate, suspend (with a reason), or archive. A student with loans out or an outstanding balance can't be archived.
* **Delete.** Deleting is possible only for *pending* accounts that have no records. Accounts with history are archived instead.
* **Other actions:** send a password-reset link, mark the e-mail as verified, export to CSV (optionally masking contact details).

## 3. Catalogue

**Books & copies** covers the following tasks:

* **Add a book.** Enter title, authors, ISBN (validated and unique), publisher, category, collection type (this decides the loan rules), call number, subjects, tags and cover image. You can create the first copies at the same time.
* **Copies.** Each copy gets an accession number and barcode automatically. On a copy you can edit its condition, cost and location, and change its status within the allowed transitions. Copies that are out on loan can't be changed by hand. Each copy has a full history.
* **Labels.** Print barcode labels for a book or a selection of copies.
* **Archive a title.** A reason is required, and no copy may be out on loan. All history is kept, and you can restore the title later.
* **Import / Export.** Download the CSV template, fill it in, and upload it. Rows with errors are listed and skipped; nothing is half-imported.
* **Categories & metadata.** Manage categories, publishers, authors, locations, collection types, departments and borrower categories. Entries that are in use can't be deleted.

**Inventory** shows copies grouped by status.

**Stocktaking** works like this:

1. Open a session (optionally for one location).
2. Scan every copy on the shelves. A USB barcode scanner works like a keyboard.
3. Close the session. Copies that should be on the shelf but were never scanned can be marked **Missing**. A missing copy that turns up later can be marked found.

## 4. Circulation

### Borrowing requests

* **Approve** a request. The system suggests an available copy, or you can pick one. Approval sets the copy aside but does not lend it.
* **Mark ready**, so the student gets a pickup notice.
* **Check out** when the student collects the book.
* **Reject** a request; a reason is required.

The screen warns you about anything that blocks the student, such as overdues, fines or limits.

### Circulation desk (walk-in checkout)

1. Scan or type the student number. The student's status, loans and balance appear.
2. Scan the copy barcodes. The due date comes from the circulation rules and skips holidays and closed days.
3. Print the loan receipt (PDF).

The same copy can never be lent twice: scanning a copy that is already out is refused.

### Returns

1. Scan the barcode. The system shows the borrower, the days late, the fine that will be charged, and whether someone is waiting for the book.
2. Choose the outcome:
   * **Normal**
   * **Damaged**: enter the damage charge.
   * **Lost**: replacement cost plus the processing fee.

If a hold is waiting, the copy is set aside for the next eligible student, who is notified. The screen tells you to put the book on the holds shelf.

### Loans

Filter loans by open, overdue, due soon, returned or lost. On a loan you can:

* **Renew.** If the system refuses, an administrator or librarian can tick **override** and enter a reason, which is audited.
* **Mark lost.**
* **Print the receipt.**

### Reservations

The reservations screen shows each title's queue in order. You can cancel a hold (a reason is required), check out a captured hold, or process the queue for a title by hand. The pickup expiry and hand-off to the next person happen automatically in the scheduled jobs.

## 5. Appointments

* The calendar and list views show all bookings. You can **confirm**, **reject**, **complete** or mark as **no-show**. A booking can't be marked complete before it starts.
* **Blackouts** close a service or resource for a period. Bookings already in that period are cancelled and the students are notified.
* **Appointment services** (administrators only) set up services, their duration and booking window, their weekly schedules, and their resources. A resource is either *exclusive* (one booking per slot) or has a *capacity* (shared).

## 6. Fines and payments

* **Fines** lists fines filtered by status, type or student. From here you can:
  * **Charge** a manual fine (damage, violation, other). Overdue fines are calculated automatically and can't be entered by hand.
  * **Waive** all or part of a fine (a reason is required).
  * **Reverse** a fine charged in error.
* **Disputes** lists the fines students have disputed. Resolve each one by upholding the fine or waiving it.
* **Payments → New**: pick the student and enter the amount and method. Non-cash methods need a reference number. The payment pays the oldest fines first, or only the fines you tick. It can never exceed the balance. A receipt opens for printing.
* **Reverse a payment** (with a reason) if it was recorded by mistake. The fines it paid are re-opened.

## 7. Reports

**Reports** has 34 reports in these groups:

| Group | Reports |
|---|---|
| Books | complete catalogue, available, borrowed, reserved/on-hold, overdue, lost & missing, damaged & under repair, archived titles, books by category, most/least borrowed, inventory summary, acquisitions, stocktaking discrepancies |
| Students | student list, recently registered, borrowing history per student, students with overdue books, students with outstanding fines, most active borrowers |
| Transactions | borrowing history, returns, borrowing requests, renewals, overdue transactions, reservation history |
| Financial | fines, payment history, daily/monthly collections, outstanding balances, waivers & adjustments |
| Appointments | appointments, resource utilisation |

Filter by date range, status, category and so on, then view the report on screen, **print** it, or export it to **CSV**, **Excel** or **PDF**. Tick **Mask personal data** to hide e-mails and phone numbers in exports. Exports are recorded in the audit log.

## 8. Website content

* **Announcements**: news and notices for the public, students or staff, with an optional start and end date.
* **Website pages**: About, Policies, Borrowing guidelines, Contact, Hours, Terms, Privacy, and the **FAQ**.
* **Holidays & closures**: dates added here push due dates forward, pause fine counting (if enabled), and block appointments.

## 9. Administration (administrators only)

### Settings

Settings cover:

* library name and contact details;
* opening days and the due time;
* pickup and hold deadlines;
* blocking rules (overdue block, maximum outstanding fine);
* lost-item fee and default replacement cost;
* registration options (open registration, e-mail verification, admin approval);
* appointment limits;
* e-mail notifications;
* automatic backups.

### Circulation rules

Each rule sets the following for a *borrower category* and/or *collection type*:

* loan days
* item limit
* renewals and renewal days
* fine per day, grace days, maximum fine
* whether holds are allowed

The most specific matching rule wins. The default rule (any category, any collection) can't be deleted. Loans keep a copy of the rule that applied when they were made, so editing a rule doesn't change existing loans.

### System & automation

This page shows:

* health checks (database, writable folders, PHP extensions, mail);
* scheduled jobs and their last runs;
* the latest error log lines.

**Run** executes the jobs immediately. This is safe to repeat, because jobs never duplicate fines or notifications.

### Backup & restore

* **Create backup** makes a full database dump in `storage/backups/` (not reachable from the web). You can download or delete it.
* **Restore** replaces the whole database. It asks for your password and requires you to type `RESTORE`. Everyone, including you, is signed out afterwards.

### Recovery

If every administrator is locked out, run this on the server:

```
php bin/create-admin.php --username=... --email=... --first=... --last=...
```

## 10. Barcode scanners

Any USB or Bluetooth scanner in *keyboard (HID) mode* works in every barcode field: desk, returns, stocktake and search. Labels use **Code 128**. Camera scanning isn't included.
