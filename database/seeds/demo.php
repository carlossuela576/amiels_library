<?php
declare(strict_types=1);

/**
 * Demo data for evaluation: sample students and realistic transactions created THROUGH the
 * service layer (so every record, fine and status follows the real business rules).
 * Generated passwords are printed once and never stored in plain text.
 */

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Services\AppointmentService;
use App\Services\CirculationService;
use App\Services\HoldService;
use App\Services\PaymentService;
use App\Services\UserService;

return static function (Database $db): void {
    if ((int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'student'") > 0) {
        echo "Demo data skipped: students already exist.\n";
        return;
    }
    $admin = $db->fetch("SELECT * FROM users WHERE role = 'staff' AND is_admin = 1 ORDER BY id LIMIT 1");
    Auth::actAs($admin);

    $cat = (int) $db->fetchColumn("SELECT id FROM borrower_categories WHERE code = 'STUDENT'");
    $dept = array_column($db->fetchAll('SELECT id, code FROM departments'), 'id', 'code');
    $people = [
        ['2023-00101', 'Maria', 'Santos', 'Reyes', 'CCS', 'BS Computer Science', 3],
        ['2023-00102', 'Juan', 'Miguel', 'Dela Cruz', 'CCS', 'BS Information Technology', 3],
        ['2024-00215', 'Andrea', null, 'Villanueva', 'CBA', 'BS Accountancy', 2],
        ['2022-00330', 'Paolo', 'Ramos', 'Garcia', 'COE', 'BS Civil Engineering', 4],
        ['2025-00412', 'Bea', null, 'Mendoza', 'CAS', 'AB Communication', 1],
        ['2024-00518', 'Carlo', 'Lim', 'Tan', 'CED', 'BS Secondary Education', 2],
    ];
    $ids = [];
    echo "\nDemo student accounts (passwords shown once):\n";
    foreach ($people as [$no, $fn, $mn, $ln, $d, $course, $yr]) {
        $username = strtolower(substr($fn, 0, 1) . preg_replace('/\W/', '', $ln));
        $password = 'Lib' . random_int(1000, 9999) . bin2hex(random_bytes(2));
        $ids[$no] = UserService::createStudent([
            'username' => $username, 'email' => "$username@student.amiel.edu.ph", 'password' => $password, 'first_name' => $fn,
            'middle_name' => $mn, 'last_name' => $ln, 'contact_number' => '09' . random_int(100000000, 999999999),
            'student_no' => $no, 'department_id' => $dept[$d], 'course' => $course, 'year_level' => $yr, 'borrower_category_id' => $cat,
        ]);
        printf("  %-12s %-14s %s\n", $no, $username, $password);
    }

    $copy = fn (string $isbn, int $n = 0) => (string) $db->fetchColumn(
        "SELECT c.barcode FROM book_copies c JOIN books b ON b.id = c.book_id WHERE b.isbn = :i AND c.status = 'available' ORDER BY c.id LIMIT 1 OFFSET $n", ['i' => $isbn]);
    $bookId = fn (string $isbn) => (int) $db->fetchColumn('SELECT id FROM books WHERE isbn = :i', ['i' => $isbn]);

    // --- History: loans made 40 days ago, returned on time and late.
    Clock::freeze(Clock::now()->modify('-40 days')->setTime(10, 0));
    $l1 = CirculationService::directCheckout('2023-00101', $copy('9780132350884'));
    $l2 = CirculationService::directCheckout('2023-00102', $copy('9780262046305'));
    $l3 = CirculationService::directCheckout('2024-00215', $copy('9780134093413'));
    Clock::travel('+5 days');
    CirculationService::returnLoan($l1, 'good');
    Clock::travel('+10 days');
    CirculationService::returnLoan($l2, 'good');          // late → overdue fine
    CirculationService::returnLoan($l3, 'fair', 'damaged', 30000, 'Water damage on pages 10–40');

    // --- Current loans: one overdue (checked out 12 days ago), others current.
    Clock::freeze(null);
    Clock::freeze(Clock::now()->modify('-12 days')->setTime(9, 30));
    CirculationService::directCheckout('2022-00330', $copy('9781119293491'));
    Clock::freeze(null);
    Clock::freeze(Clock::now()->modify('-3 days')->setTime(14, 0));
    CirculationService::directCheckout('2023-00101', $copy('9780061120084'));
    CirculationService::directCheckout('2025-00412', $copy('9780451524935')); // only copy of 1984 → reservations possible
    Clock::freeze(null);

    // --- Payment for the late return (partial).
    $fine = $db->fetch("SELECT * FROM fines WHERE user_id = :u AND fine_type = 'overdue' LIMIT 1", ['u' => $ids['2023-00102']]);
    if ($fine) {
        PaymentService::record($ids['2023-00102'], 1000, 'cash', null, [(int) $fine['id']], 'Partial payment at desk');
    }

    // --- Requests and reservations.
    CirculationService::request($ids['2024-00518'], $bookId('9789712715297'), 'For Rizal course');
    $r2 = CirculationService::request($ids['2023-00102'], $bookId('9781492056355'));
    CirculationService::approve($r2);
    HoldService::place($ids['2023-00101'], $bookId('9780451524935'));
    HoldService::place($ids['2024-00518'], $bookId('9780451524935'));

    // --- Overdue processing (as cron would do), then an appointment.
    App\Services\SchedulerService::run('overdues', 'install');
    $svc = (int) $db->fetchColumn("SELECT id FROM appointment_services WHERE name = 'Study Room Booking'");
    for ($i = 1; $i <= 10; $i++) {
        $day = Clock::today()->modify("+$i days");
        $slots = AppointmentService::slots($svc, $day->format('Y-m-d'));
        if ($slots) {
            AppointmentService::book($ids['2023-00101'], $svc, $slots[1]['start'] ?? $slots[0]['start'], null, 'Group thesis meeting');
            break;
        }
    }
    Auth::actAs(null);
    echo "Demo transactions created (loans, returns, fines, payment, requests, reservations, appointment).\n";
};
