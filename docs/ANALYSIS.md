# System Analysis

## 1. Purpose and scope

Amiel's Library is a web-based system for a school or institutional library with two user groups:

* **Students/Borrowers** (self-service)
* **Librarians/Administrators** (staff)

It replaces manual logbooks and spreadsheets for:

* cataloguing
* tracking individual copies
* circulation
* reservations
* appointments
* fines and payments
* reporting

## 2. Research: what established systems do

Three open-source integrated library systems were reviewed for **workflows and rules**. Their branding, code and screens were not copied.

| System | Ideas adopted | Where they appear here |
|---|---|---|
| **Koha** | **Circulation and fine rules matrix** (patron category × item type → loan period, renewals, fine/day, grace period, fine cap); a holds queue that targets the next available item; fines accrue daily until return, then become final; patron blocks for overdues and fine thresholds | `circulation_rules` with *most-specific rule wins*; the rule is copied onto each loan so later edits don't rewrite history; `FineService` accrual with a unique key per loan; eligibility checks on request, approval and checkout |
| **Evergreen** | A strict **item status model** (Available, Checked out, On holds shelf, In transit, Missing, Lost, Damaged…); **hold capture**, where one copy is set aside for one hold with a shelf-expire date; a **booking module** for reservable resources | `CopyStatusService` transition matrix with history; `reservations.captured_copy_id` (unique); pickup deadlines; appointment services/resources/schedules |
| **SLiMS** | A simple **OPAC**; item codes and barcode label printing; **stocktake** sessions that compare scanned items with expected items; loan rules per member type and collection type | Public catalogue with availability per copy; Code 128 labels; stocktaking sessions with "not scanned → missing" reconciliation |

Common patterns that were also adopted:

* separating a **title (bibliographic record)** from its **copies (items)**;
* receipts with official numbers;
* holiday calendars that push due dates forward;
* an audit trail of staff actions.

## 3. Feature classification

| Tier | Features | Status |
|---|---|---|
| **Essential** | Registration and login; role-based access; user management; titles and copies; copy statuses; borrowing requests → approval → pickup → checkout; desk checkout; returns; renewals; holds queue; overdue detection; fines; payments with receipts; dashboards; reports; settings; CMS; audit log | **Built and tested** |
| **Recommended** | In-app and e-mail notifications with preferences; scheduled automation; barcode generation and keyboard-wedge scanning; PDF receipts and student records; cover upload; stocktaking; holidays and closures; backup and restore; autocomplete; advanced filters; new and popular titles; "borrowers also borrowed"; CSV import and export; system health page; responsive layout | **Built** |
| **Optional** | Multiple branches (locations with branch and shelf; one branch seeded); study-room and equipment booking (appointment resources); privacy masking in exports | **Built, minimal** |
| **Deferred** | E-books / digital lending, course reserves, acquisitions and suppliers, donations workflow, serials, inter-library loan, RFID, external ISBN lookup, SSO / LDAP, public REST API, online payment gateway, SMS, camera barcode scanning | **Not built.** Reasons are in §6 |

## 4. Roles and permissions

| Capability | Student | Librarian (staff) | Administrator (staff + admin flag) |
|---|---|---|---|
| Public catalogue, pages | ✓ | ✓ | ✓ |
| Own requests, loans, holds, fines, appointments, profile | ✓ | n/a | n/a |
| Students, catalogue, copies, inventory, circulation, holds, appointments, fines, payments, reports, CMS, holidays, audit log | ✗ | ✓ | ✓ |
| Librarian accounts, settings, circulation rules, appointment service set-up, backups/restore, system & activity pages, audit before/after details | ✗ | ✗ | ✓ |

How the roles are enforced:

* Public registration always creates a **student** account; role fields sent in the request are ignored.
* Staff accounts are created only by an administrator.
* The last active administrator cannot be deactivated.

## 5. Key business rules

The rules below are implemented in `app/Services`, inside database transactions, and checked server-side.

### Eligibility

A student is **blocked from new requests, holds and appointments** in any of these cases:

* the account is not active (pending, suspended or archived);
* they have an overdue item, when *Block on overdue* is on;
* their outstanding fines are above *Max outstanding fine* (disputed fines don't count while under review);
* they have reached their item limit (open loans plus active requests).

### Copy statuses

The statuses are:

* Available
* Requested
* Reserved
* On Hold
* Borrowed
* Overdue
* Lost
* Damaged
* Under Repair
* In Transit
* Missing
* Archived
* Discarded

Only listed transitions are allowed, and every change is written to the history. For example, a Borrowed copy can't be archived or edited by hand.

### Concurrency

* Checkout, approval and hold capture lock the copy row (`SELECT … FOR UPDATE`).
* A unique index means a copy can never have two open loans, even if two desks scan it at the same moment.
* Payments lock the fine rows they pay.

### Request flow

1. **Pending**
2. **Approved**: a copy is allocated and set to *On Hold*.
3. **Ready for pickup**: a pickup deadline is set.
4. **Checked out**

A request can instead end as **Rejected** (needs a reason), **Cancelled** (by the student) or **Expired** (pickup deadline passed; the copy goes to the next hold or back to the shelf).

### Due dates

Due date = checkout date + loan days from the rule, at the configured due time. A due date that falls on a holiday or closed day moves to the next open day.

### Renewal

A renewal is refused in any of these cases:

* the renewal limit has been reached;
* someone is waiting for the title;
* the item is overdue (unless allowed);
* the account is ineligible.

Staff can override a refusal; the override needs a reason and is audited.

### Holds

* A hold is allowed only when no copy is available.
* The queue is FIFO.
* On return, the copy is captured for the first **eligible** person in the queue. Ineligible people are skipped and notified.
* Uncollected holds expire, and the copy moves to the next person.

### Fines

| Fine | How it is charged |
|---|---|
| Overdue | Rate × chargeable days. The grace period is not charged if the item is returned within it. Closed days can be skipped. Capped at the rule's maximum and optionally at the item's cost. |
| Lost | Replacement cost (copy cost or the default) plus a processing fee. |
| Damage | An amount the librarian assesses. |

Overdue fines accrue once per loan, through a unique key, and become final when the item is returned.

### Payments

* Payments are in integer cents, can be partial, and can never exceed the balance.
* Each payment gets an official receipt number.
* A reversal re-opens the balances it paid.
* Waivers need a reason and are audited.
* Disputed fines are frozen until resolved.

### Appointments

* Slots come from the service duration, weekly schedules, blackouts and holidays.
* Exclusive resources take one booking per slot; shared resources take bookings up to their capacity.
* A student cannot book overlapping slots, book in the past, or exceed the active-appointment limit.
* Repeated no-shows suspend booking rights for a period.

### Accounts

Users with any transactions are never hard-deleted; they can only be archived. Titles are archived, never deleted, so loan history stays intact.

## 6. Assumptions

1. **One library branch** is seeded. The `locations` table already has branch and shelf fields, so more branches can be added in the UI.
2. **Money** is in Philippine pesos (₱) and stored as DECIMAL(10,2). Calculations use integer cents.
3. **Time zone** is Asia/Manila. Due times default to 17:00. The library is open Monday–Saturday by default; both can be changed in Settings.
4. **Student identity** is the student number, which is unique. Usernames are unique, and so are e-mail addresses (case-insensitive).
5. **Payments are made at the counter** (cash, GCash, bank transfer…). Staff record them; non-cash payments need a reference number. There is no online payment gateway.
6. **Barcode scanners act as keyboards** (keyboard-wedge), which works with nearly all USB scanners.
7. **E-mail** uses SMTP when configured; otherwise mail goes to `storage/mail/` and only in-app notifications reach users.
8. **Self-registration** creates active student accounts by default. Settings can require e-mail verification and/or admin approval.

## 7. Deferred items: reasons

| Deferred item | Reason |
|---|---|
| Online payment gateway | Needs a merchant account and real credentials |
| SSO / LDAP | Needs the institution's identity provider |
| External ISBN lookup | Needs internet access and a third-party API; the system is meant to work offline |
| Camera barcode scanning | Not bundled, to keep it simple; typing or keyboard-wedge scanners cover the need |
| E-books, ILL, serials, acquisitions | Separate modules, outside the brief's core workflow |

The schema has room for most of these: for example, `acquisition_records` already exists, and `payments.method` and `reference_no` are already there.
