# Database Design

## Overview

* 55 InnoDB tables, utf8mb4.
* Created by `database/migrations/0001_initial_schema.sql`, which is applied by `bin/install.php` / `bin/migrate.php`.
* Money is `DECIMAL(10,2)`. Date-times are stored in the application time zone.
* Foreign keys enforce relationships. Integrity rules that must survive bugs and races are enforced by **unique indexes**, as well as by the code.

| Guard | Guarantee |
|---|---|
| `book_copies.accession_no`, `book_copies.barcode` UNIQUE | no duplicate item identifiers |
| `books.isbn` UNIQUE (nullable) | no duplicate titles by ISBN |
| `loans.open_copy_id` UNIQUE | set to the copy id while the loan is open, NULL after return, so **a copy can never be on two open loans** |
| `reservations.captured_copy_id` UNIQUE | a copy is set aside for at most one hold |
| `fines.auto_key` UNIQUE | one overdue fine per loan, however often the cron job runs |
| `notifications.dedupe_key` UNIQUE | reminders and digests are never sent twice |
| `payments.receipt_no` UNIQUE | official receipt numbers (`sequences` table) |
| `users.username`, `users.email`, `student_profiles.student_no` UNIQUE | duplicate registration impossible |

## Entity-relationship diagram (core)

```mermaid
erDiagram
    users ||--o| student_profiles : "has"
    users ||--o| librarian_profiles : "has"
    student_profiles }o--|| borrower_categories : "category"
    student_profiles }o--o| departments : "department"

    books }o--o| categories : "category"
    books }o--o| publishers : "publisher"
    books }o--|| collection_types : "collection"
    books ||--o{ book_authors : ""
    authors ||--o{ book_authors : ""
    books ||--o{ book_subjects : ""
    books ||--o{ book_tags : ""
    books ||--o{ book_copies : "copies"
    book_copies }o--o| locations : "shelved at"
    book_copies ||--o{ copy_status_history : "status log"

    circulation_rules }o--o| borrower_categories : "for"
    circulation_rules }o--o| collection_types : "for"

    users ||--o{ borrowing_requests : "requests"
    borrowing_requests }o--|| books : "title"
    borrowing_requests }o--o| book_copies : "allocated copy"
    borrowing_requests |o--o| loans : "fulfilled by"

    users ||--o{ loans : "borrows"
    loans }o--|| book_copies : "copy"
    loans }o--o| circulation_rules : "rule snapshot"
    loans ||--o{ loan_renewals : ""
    loans ||--o| return_records : ""

    users ||--o{ reservations : "holds"
    reservations }o--|| books : "title"
    reservations }o--o| book_copies : "captured copy"
    reservations ||--o{ reservation_history : ""

    users ||--o{ fines : "owes"
    fines }o--o| loans : "for loan"
    fines }o--o| appointments : "for no-show"
    fines ||--o{ fine_adjustments : "waivers"
    fines ||--o{ fine_disputes : ""
    users ||--o{ payments : "pays"
    payments ||--o{ payment_allocations : ""
    fines ||--o{ payment_allocations : ""

    appointment_services ||--o{ appointment_resources : ""
    appointment_services ||--o{ appointment_schedules : ""
    appointment_services ||--o{ appointment_blackouts : ""
    users ||--o{ appointments : "books"
    appointments }o--|| appointment_services : ""
    appointments }o--|| appointment_resources : ""

    stocktaking_sessions ||--o{ stocktaking_records : ""
    stocktaking_records }o--|| book_copies : "scanned"
    users ||--o{ audit_logs : "actor"
    users ||--o{ notifications : ""
```

Not drawn: lookup and support tables (`subjects`, `tags`, `book_images`, `acquisition_records`, `inventory_logs`, `holidays`, `email_verifications`, `password_reset_tokens`, `remember_tokens`, `login_attempts`, `notification_preferences`, `system_settings`, `announcements`, `content_pages`, `faqs`, `activity_logs`, `scheduler_runs`, `sequences`, `schema_migrations`). Most of them reference `users` through `created_by`, `updated_by` or `user_id`.

## Table groups

**Users and access**

| Table | Contents |
|---|---|
| `users` | one row per person; `role` = `student` or `staff`; `is_admin` for administrators; `status` = pending, active, suspended or archived |
| `student_profiles` | student number, course, year, department, borrower category |
| `librarian_profiles` | employee number, position |
| `borrower_categories` | e.g. Undergraduate, Graduate, Faculty; this is what circulation rules key on |
| Tokens | `email_verifications`, `password_reset_tokens`, `remember_tokens` store only **SHA-256 hashes** and have expiry times |
| `login_attempts` | feeds the lockout throttle |

**Catalogue and inventory**

| Table | Contents |
|---|---|
| `books` | the bibliographic record (title, ISBN, edition, year, call number, description, cover); `status` = active or archived |
| `book_copies` | the physical item (accession number, barcode, condition, cost, location, status); every status change is written to `copy_status_history` |
| `inventory_logs` | additions, edits and withdrawals |
| `stocktaking_sessions` / `stocktaking_records` | stocktake runs and the copies scanned in each |

**Circulation**

| Table | Contents |
|---|---|
| `circulation_rules` | the policy matrix; NULL means "any". The most specific match wins |
| `borrowing_requests` | the online request workflow |
| `loans` | the checkout itself, with the rule's loan, fine and renewal values **copied in**, so editing a rule doesn't change past loans |
| `loan_renewals`, `return_records` | renewal and return details (outcome normal, damaged or lost; amounts) |
| `reservations` | the hold queue (FIFO by `placed_at`) and its status history |

**Appointments**

| Table | Contents |
|---|---|
| `appointment_services` | e.g. research consultation, study room |
| `appointment_resources` | desks or rooms, either *exclusive* or with a *capacity* |
| `appointment_schedules` | weekly hours (ISO weekday 1 = Monday) |
| `appointment_blackouts` | closures |
| `appointments` | the bookings |

**Fines and payments**

| Table | Contents |
|---|---|
| `fines` | type (overdue, lost, damaged, unreturned, violation, appointment, other), amount, amount paid, amount waived, status |
| `payments` | the money received, with an official receipt number |
| `payment_allocations` | how each payment was split across fines (so reversals are exact) |
| `fine_adjustments` | waivers and reversals |
| `fine_disputes` | student disputes |

**Administration**

| Table | Contents |
|---|---|
| `system_settings` | typed key/value settings |
| `announcements`, `content_pages`, `faqs` | CMS content |
| `audit_logs` | who did what, with before/after JSON and IP |
| `activity_logs` | logins and other activity |
| `scheduler_runs` | the job history |

## Deletion policy

Users, books and copies with history are **archived, never deleted**:

* Users with transactions can only be archived.
* Titles are archived only when no copy is out.
* Copies are moved to *Archived* or *Lost*.

A pending account that has no records at all can be deleted.
