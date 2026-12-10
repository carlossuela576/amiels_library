<?php
declare(strict_types=1);

/**
 * Base seed: reference data, default settings, circulation rules, CMS pages, appointment services
 * and a starter catalogue with physical copies. Contains NO user accounts or passwords.
 */

use App\Core\Database;

return static function (Database $db): void {
    $settings = [
        // general
        ['library_name', "Amiel's Library", 'string', 'general', 'Library name'],
        ['institution_name', 'Amiel Institute of Learning', 'string', 'general', 'Institution name'],
        ['library_address', '2/F Learning Resource Center, Main Campus', 'string', 'general', 'Address'],
        ['library_phone', '(02) 8123 4567', 'string', 'general', 'Contact number'],
        ['library_email', 'library@amiel.edu.ph', 'string', 'general', 'Library e-mail'],
        ['operating_hours', "Monday–Friday: 7:30 AM – 6:00 PM\nSaturday: 8:00 AM – 12:00 NN\nSunday & holidays: Closed", 'text', 'general', 'Operating hours'],
        ['currency_code', 'PHP', 'string', 'general', 'Currency code'],
        ['currency_symbol', '₱', 'string', 'general', 'Currency symbol'],
        ['timezone', 'Asia/Manila', 'string', 'general', 'Time zone'],
        ['date_format', 'M j, Y', 'string', 'general', 'Date format (PHP)'],
        ['default_language', 'English', 'string', 'general', 'Default catalogue language'],
        ['academic_year', '2026–2027', 'string', 'general', 'Academic year'],
        ['theme_color', '#17314f', 'string', 'general', 'Primary colour'],
        ['logo_path', '', 'string', 'general', 'Logo'],
        // circulation
        ['open_days', '[1,2,3,4,5,6]', 'json', 'circulation', 'Open weekdays (1=Mon … 7=Sun)'],
        ['due_time', '17:00', 'time', 'circulation', 'Time of day items are due'],
        ['pickup_days', '2', 'int', 'circulation', 'Pickup window for approved requests (open days)'],
        ['hold_pickup_days', '3', 'int', 'circulation', 'Pickup window for ready reservations (open days)'],
        ['request_auto_approve', '0', 'bool', 'circulation', 'Automatically approve eligible requests'],
        ['allow_renew_overdue', '0', 'bool', 'circulation', 'Allow renewal of overdue items'],
        ['allow_checkout_over_holds', '0', 'bool', 'circulation', 'Allow walk-in checkout when others are waiting'],
        ['block_on_overdue', '1', 'bool', 'circulation', 'Block new loans while items are overdue'],
        ['max_outstanding_fine', '100.00', 'decimal', 'circulation', 'Block borrowing when fines exceed'],
        ['due_soon_days', '2', 'int', 'circulation', 'Send "due soon" reminder N days before'],
        ['overdue_reminder_interval_days', '3', 'int', 'circulation', 'Repeat overdue reminders every N days'],
        ['skip_closed_days_in_fines', '1', 'bool', 'circulation', 'Do not charge fines for closed days'],
        ['max_fine_default', '200.00', 'decimal', 'circulation', 'Default maximum overdue fine per loan'],
        ['cap_fine_at_item_cost', '1', 'bool', 'circulation', 'Cap overdue fine at item cost'],
        ['default_replacement_cost', '500.00', 'decimal', 'circulation', 'Default replacement cost (lost items)'],
        ['lost_processing_fee', '50.00', 'decimal', 'circulation', 'Lost item processing fee'],
        ['refund_lost_fee_on_found', '1', 'bool', 'circulation', 'Reverse unpaid lost charge when item is found'],
        ['accession_prefix', 'ACC', 'string', 'circulation', 'Accession number prefix'],
        ['barcode_prefix', 'AL', 'string', 'circulation', 'Barcode prefix'],
        // accounts
        ['registration_enabled', '1', 'bool', 'accounts', 'Allow online student registration'],
        ['require_email_verification', '0', 'bool', 'accounts', 'Require e-mail verification before borrowing'],
        ['require_admin_approval', '0', 'bool', 'accounts', 'New registrations need librarian approval'],
        ['password_min_length', '8', 'int', 'accounts', 'Minimum password length'],
        ['remember_me_enabled', '1', 'bool', 'accounts', 'Allow "remember me" sign-in'],
        // appointments
        ['appointments_enabled', '1', 'bool', 'appointments', 'Enable appointments module'],
        ['max_active_appointments', '3', 'int', 'appointments', 'Max upcoming appointments per borrower'],
        ['no_show_limit', '3', 'int', 'appointments', 'Pause booking after N no-shows (0 = never)'],
        ['no_show_window_days', '60', 'int', 'appointments', 'No-show counting window (days)'],
        // notifications & maintenance
        ['email_notifications_enabled', '1', 'bool', 'notifications', 'Send e-mail notifications'],
        ['auto_backup_enabled', '0', 'bool', 'maintenance', 'Daily automatic backup'],
        ['backup_retention', '14', 'int', 'maintenance', 'Backups to keep'],
    ];
    foreach ($settings as [$k, $v, $t, $g, $l]) {
        $db->query('INSERT IGNORE INTO system_settings (`key`, `value`, type, `group`, label) VALUES (:k, :v, :t, :g, :l)',
            ['k' => $k, 'v' => $v, 't' => $t, 'g' => $g, 'l' => $l]);
    }

    foreach ([['STUDENT', 'Student', 'Undergraduate and senior high students'], ['GRAD', 'Graduate student', 'Graduate / post-graduate students'],
              ['FACULTY', 'Faculty', 'Teaching staff borrowing through the student portal']] as [$c, $n, $d]) {
        $db->query('INSERT IGNORE INTO borrower_categories (code, name, description) VALUES (:c, :n, :d)', ['c' => $c, 'n' => $n, 'd' => $d]);
    }
    foreach ([['GEN', 'General Circulation', 1], ['REF', 'Reference', 0], ['FIL', 'Filipiniana', 1], ['RES', 'Reserve (3-day)', 1], ['FIC', 'Fiction', 1]] as [$c, $n, $l]) {
        $db->query('INSERT IGNORE INTO collection_types (code, name, is_loanable) VALUES (:c, :n, :l)', ['c' => $c, 'n' => $n, 'l' => $l]);
    }
    foreach ([['CCS', 'College of Computer Studies'], ['CBA', 'College of Business and Accountancy'], ['CAS', 'College of Arts and Sciences'],
              ['COE', 'College of Engineering'], ['CED', 'College of Education'], ['SHS', 'Senior High School']] as [$c, $n]) {
        $db->query('INSERT IGNORE INTO departments (code, name) VALUES (:c, :n)', ['c' => $c, 'n' => $n]);
    }
    foreach ([['000', 'General Works'], ['100', 'Philosophy & Psychology'], ['200', 'Religion'], ['300', 'Social Sciences'], ['400', 'Language'],
              ['500', 'Science & Mathematics'], ['600', 'Technology & Applied Sciences'], ['700', 'Arts & Recreation'], ['800', 'Literature'],
              ['900', 'History & Geography'], ['CS', 'Computer Science']] as [$c, $n]) {
        $db->query('INSERT IGNORE INTO categories (code, name) VALUES (:c, :n)', ['c' => $c, 'n' => $n]);
    }
    foreach ([['Main Library', 'General Collection', 1], ['Main Library', 'Reference Section', 0], ['Main Library', 'Filipiniana Section', 0],
              ['Main Library', 'Circulation Desk', 1]] as [$b, $n, $p]) {
        $db->query('INSERT IGNORE INTO locations (branch, name, is_pickup) VALUES (:b, :n, :p)', ['b' => $b, 'n' => $n, 'p' => $p]);
    }

    $cat = fn (string $code) => (int) $db->fetchColumn('SELECT id FROM borrower_categories WHERE code = :c', ['c' => $code]);
    $ct = fn (string $code) => (int) $db->fetchColumn('SELECT id FROM collection_types WHERE code = :c', ['c' => $code]);
    if ((int) $db->fetchColumn('SELECT COUNT(*) FROM circulation_rules') === 0) {
        $rules = [
            // category, collection, loan_days, max_items, renewals, renewal_days, fine/day, grace, max_fine, holds, max_holds
            [null, null, 7, 3, 1, 7, '5.00', 1, '200.00', 1, 3],
            [$cat('GRAD'), null, 14, 5, 2, 14, '5.00', 1, '200.00', 1, 5],
            [$cat('FACULTY'), null, 30, 10, 3, 30, '0.00', 0, null, 1, 10],
            [null, $ct('RES'), 3, 3, 0, 3, '10.00', 0, '150.00', 1, 2],
            [null, $ct('FIC'), 14, 3, 1, 7, '5.00', 1, '200.00', 1, 3],
        ];
        foreach ($rules as $r) {
            $db->insert('circulation_rules', array_combine(
                ['borrower_category_id', 'collection_type_id', 'loan_days', 'max_items', 'max_renewals', 'renewal_days', 'fine_per_day', 'grace_days', 'max_fine', 'holds_allowed', 'max_holds'], $r));
        }
    }

    $pages = [
        'about' => ['About the Library', "# Welcome to Amiel's Library\n\nThe library supports the teaching, learning and research needs of students and faculty with print collections, study spaces and research assistance.\n\n## Our collections\n- General circulation books\n- Reference materials (in-library use only)\n- Filipiniana collection\n- Reserve books for course requirements"],
        'policies' => ['Library Policies', "## General policies\n- A valid student account is required to borrow materials.\n- Borrowers are responsible for items checked out to their account.\n- Overdue items incur daily fines as set by the library.\n- Lost or damaged items must be paid for at replacement cost plus a processing fee.\n- Accounts with overdue items or unpaid fines above the limit cannot borrow until settled."],
        'borrowing-guidelines' => ['Borrowing Guidelines', "## How to borrow\n1. Search the catalogue and open the book's page.\n2. Click **Request to borrow** if a copy is available, or **Reserve** if all copies are out.\n3. Wait for the approval notification, then collect the book at the circulation desk before the pickup deadline.\n4. Return the book on or before the due date. You may renew online if no one has reserved it."],
        'contact' => ['Contact Us', "## Contact the library\n**Location:** 2/F Learning Resource Center, Main Campus\n\n**Phone:** (02) 8123 4567\n\n**E-mail:** library@amiel.edu.ph"],
        'hours' => ['Operating Schedule', "## Regular hours\n- Monday–Friday: 7:30 AM – 6:00 PM\n- Saturday: 8:00 AM – 12:00 NN\n- Sundays and holidays: Closed\n\nSchedule changes are posted as announcements."],
        'terms' => ['Terms and Conditions', "## Terms of use\nBy using the library portal you agree to use it only for legitimate library purposes, keep your password confidential and comply with library policies."],
        'privacy' => ['Privacy Notice', "## Privacy notice\nThe library collects your name, student number, contact details and borrowing records only to provide library services, in accordance with the Data Privacy Act of 2012 (RA 10173).\n\n- Borrowing history is visible only to you and authorised library staff.\n- Records are kept for as long as needed for circulation, accountability and audit purposes.\n- You may request access to or correction of your personal data at the circulation desk."],
    ];
    foreach ($pages as $slug => [$title, $body]) {
        $db->query('INSERT IGNORE INTO content_pages (slug, title, body) VALUES (:s, :t, :b)', ['s' => $slug, 't' => $title, 'b' => $body]);
    }
    if ((int) $db->fetchColumn('SELECT COUNT(*) FROM faqs') === 0) {
        $faqs = [
            ['How many books can I borrow?', 'Students may borrow up to 3 items at a time for 7 days. Limits depend on your borrower category and are shown on your dashboard.'],
            ['Can I renew a book?', 'Yes, once, from My Borrowed Books — as long as the item is not overdue and nobody has reserved it.'],
            ['What happens if I return a book late?', 'A daily overdue fine is charged after a 1-day grace period, up to a maximum per item. Closed days are not charged.'],
            ['What is the difference between a request and a reservation?', 'A request asks for a copy that is on the shelf now. A reservation puts you in the queue for a title whose copies are all borrowed.'],
            ['I think a fine is wrong. What can I do?', 'Open My Fines and click "Dispute". Collection of a disputed fine is paused until a librarian reviews it.'],
        ];
        foreach ($faqs as $i => [$q, $a]) {
            $db->insert('faqs', ['question' => $q, 'answer' => $a, 'sort_order' => $i]);
        }
    }

    if ((int) $db->fetchColumn('SELECT COUNT(*) FROM appointment_services') === 0) {
        $svc = [
            ['Research Consultation', 'One-on-one help finding sources, databases and citations for your research.', 30, 0, 21, 2,
                [['Librarian Desk 1', 1, 1]], [[1, '09:00', '12:00'], [1, '13:00', '16:00'], [3, '09:00', '12:00'], [3, '13:00', '16:00'], [5, '09:00', '12:00']]],
            ['Study Room Booking', 'Reserve a group study room (up to 6 people).', 60, 0, 14, 1,
                [['Study Room A', 1, 1], ['Study Room B', 1, 1]], [[1, '08:00', '17:00'], [2, '08:00', '17:00'], [3, '08:00', '17:00'], [4, '08:00', '17:00'], [5, '08:00', '17:00']]],
            ['Computer Workstation', 'Use a library workstation with research software.', 60, 0, 7, 1,
                [['Workstation Area (10 PCs)', 10, 0]], [[1, '08:00', '17:00'], [2, '08:00', '17:00'], [3, '08:00', '17:00'], [4, '08:00', '17:00'], [5, '08:00', '17:00'], [6, '08:00', '12:00']]],
            ['Thesis Archive Access', 'Supervised access to the thesis and dissertation archive. Requires librarian approval.', 60, 1, 30, 24,
                [['Archive Room', 2, 0]], [[2, '13:00', '16:00'], [4, '13:00', '16:00']]],
        ];
        foreach ($svc as [$name, $desc, $dur, $appr, $ahead, $cancel, $resources, $sched]) {
            $sid = $db->insert('appointment_services', ['name' => $name, 'description' => $desc, 'duration_minutes' => $dur,
                'requires_approval' => $appr, 'max_days_ahead' => $ahead, 'cancel_hours_before' => $cancel]);
            foreach ($resources as [$rn, $cap, $ex]) {
                $db->insert('appointment_resources', ['service_id' => $sid, 'name' => $rn, 'capacity' => $cap, 'is_exclusive' => $ex]);
            }
            foreach ($sched as [$wd, $s, $e]) {
                $db->insert('appointment_schedules', ['service_id' => $sid, 'weekday' => $wd, 'start_time' => $s, 'end_time' => $e]);
            }
        }
    }

    $year = (int) date('Y');
    foreach ([["New Year's Day", "$year-01-01"], ['Independence Day', "$year-06-12"], ['National Heroes Day', date('Y-m-d', strtotime("last monday of august $year"))],
              ["All Saints' Day", "$year-11-01"], ['Bonifacio Day', "$year-11-30"], ['Christmas Day', "$year-12-25"], ['Rizal Day', "$year-12-30"],
              ["New Year's Day", ($year + 1) . '-01-01']] as [$n, $d]) {
        if (!$db->fetchColumn('SELECT COUNT(*) FROM holidays WHERE start_date = :d', ['d' => $d])) {
            $db->insert('holidays', ['name' => $n, 'start_date' => $d, 'end_date' => $d]);
        }
    }

    if ((int) $db->fetchColumn('SELECT COUNT(*) FROM announcements') === 0) {
        $db->insert('announcements', ['title' => 'Welcome to the new library portal', 'type' => 'announcement', 'audience' => 'public', 'is_pinned' => 1,
            'body' => 'You can now search the catalogue, request and reserve books, renew loans, book study rooms and check your fines online.', 'publish_at' => date('Y-m-d H:i:s')]);
        $db->insert('announcements', ['title' => 'Extended hours during final examinations', 'type' => 'news', 'audience' => 'public',
            'body' => 'The library will be open until 8:00 PM on weekdays during the final examination period.', 'publish_at' => date('Y-m-d H:i:s')]);
    }

    // Starter catalogue — real, well-known titles with valid ISBN-13s.
    if ((int) $db->fetchColumn('SELECT COUNT(*) FROM books') === 0) {
        require __DIR__ . '/catalog.php';
    }
};
