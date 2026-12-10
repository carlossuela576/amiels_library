<?php
declare(strict_types=1);

/**
 * Amiel's Library — automated acceptance test suite.
 *
 *   php tests/run.php            run everything (service + HTTP + concurrency)
 *   php tests/run.php --no-http  skip the HTTP tests (no web server is started)
 *
 * Uses a SEPARATE database (DB_DATABASE + "_test", e.g. amiels_library_test) that is dropped and
 * re-created on every run, so your real data is never touched. Requires MySQL to be running.
 */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
$base = dirname(__DIR__);

// Resolve the test database name before bootstrapping (getenv() wins over .env).
$envDb = 'amiels_library';
if (is_file("$base/.env") && preg_match('/^DB_DATABASE=(.+)$/m', (string) file_get_contents("$base/.env"), $m)) {
    $envDb = trim($m[1], " \"'\r");
}
$testDb = getenv('TEST_DB_DATABASE') ?: $envDb . '_test';
putenv("DB_DATABASE=$testDb");
putenv('MAIL_DRIVER=log');
putenv('APP_DEBUG=false');

require $base . '/app/bootstrap.php';
require __DIR__ . '/lib.php';

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\Money;
use App\Core\Settings;
use App\Core\Validator;
use App\Core\ValidationException;
use App\Services\AppointmentService;
use App\Services\AuthService;
use App\Services\BackupService;
use App\Services\CatalogService;
use App\Services\CirculationService;
use App\Services\CopyStatusService;
use App\Services\DashboardService;
use App\Services\DocumentService;
use App\Services\FineService;
use App\Services\HoldService;
use App\Services\PaymentService;
use App\Services\PolicyService;
use App\Services\ReportService;
use App\Services\SchedulerService;
use App\Services\UserService;

$opts = getopt('', ['no-http']);
$T = new TestRunner();

// ------------------------------------------------------------------ fresh test database
$cfg = Config::get('db');
if ($cfg['database'] === $envDb) {
    exit("Refusing to run: test database name equals the live database.\n");
}
echo "Preparing test database `{$cfg['database']}`…\n";
Migrator::dropDatabase($cfg);
Migrator::createDatabase($cfg);
Database::setInstance(null);
$db = Database::get();
Migrator::migrate($db);
(require $base . '/database/seeds/base.php')($db);
Settings::flush();

// Fixed "today": Monday 9 November 2026, 10:00 (Asia/Manila). Library open Mon–Sat; 30 Nov is a holiday.
Clock::freeze(new DateTimeImmutable('2026-11-09 10:00:00'));
$at = fn (string $s) => Clock::freeze(new DateTimeImmutable($s));

// ------------------------------------------------------------------ fixtures
Auth::actAs(null);
$adminId = UserService::createStaff(['username' => 'testadmin', 'email' => 'admin@test.local', 'password' => 'Adm1n!Pass#2026', 'first_name' => 'Ada',
    'last_name' => 'Admin', 'employee_no' => 'T-ADM', 'is_admin' => 1]);
$admin = $db->fetch('SELECT * FROM users WHERE id = :id', ['id' => $adminId]);
Auth::actAs($admin);

$mkStudent = function (string $no, string $first, string $cat = 'STUDENT') use ($db): array {
    $catId = (int) $db->fetchColumn('SELECT id FROM borrower_categories WHERE code = :c', ['c' => $cat]);
    $id = UserService::createStudent(['username' => strtolower($first) . $no, 'email' => strtolower($first) . "$no@test.local", 'password' => 'Stud3nt!Pass',
        'first_name' => $first, 'middle_name' => '', 'last_name' => 'Tester', 'contact_number' => '', 'student_no' => $no,
        'department_id' => '', 'course' => '', 'year_level' => '', 'borrower_category_id' => $catId]);
    return $db->fetch('SELECT u.*, sp.student_no FROM users u JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = :id', ['id' => $id]);
};
$GLOBALS['mkStudent'] = $mkStudent;
$asStaff = fn () => Auth::actAs($admin);
$asUser = fn (array $u) => Auth::actAs($db->fetch('SELECT * FROM users WHERE id = :id', ['id' => $u['id']]));
$copyStatus = fn (int $id) => (string) $db->fetchColumn('SELECT status FROM book_copies WHERE id = :id', ['id' => $id]);
$fineOf = fn (int $loanId, string $type = 'overdue') => $db->fetch("SELECT * FROM fines WHERE loan_id = :l AND fine_type = :t AND status <> 'reversed' ORDER BY id DESC LIMIT 1", ['l' => $loanId, 't' => $type]);
$newBook = function (string $title, int $copies, string $ct = 'GEN', string $cost = '1000.00') use ($db): array {
    $ctId = (int) $db->fetchColumn('SELECT id FROM collection_types WHERE code = :c', ['c' => $ct]);
    $id = CatalogService::saveBook(['isbn' => '', 'title' => $title, 'subtitle' => '', 'authors' => 'Test Author', 'publisher' => 'Test Press',
        'publication_year' => '2020', 'edition' => '', 'category_id' => '', 'collection_type_id' => $ctId, 'language' => 'English',
        'call_number' => '', 'description' => '', 'pages' => '', 'acquisition_source' => 'purchase', 'subjects' => '', 'tags' => '', 'holds_allowed' => 1]);
    $ids = $copies ? CatalogService::addCopies($id, $copies, ['location_id' => '', 'shelf' => '', 'acquisition_date' => '', 'acquisition_cost' => $cost,
        'condition' => 'new', 'notes' => '']) : [];
    return ['id' => $id, 'copies' => $ids];
};

// ==================================================================== 1–4 accounts (service level; HTTP versions below)
$T->section('Accounts & registration');

$T->test('1. A student successfully registers', function () use ($db) {
    $r = AuthService::register(['username' => 'newstudent', 'email' => 'New.Student@test.local', 'password' => 'Secur3!Pass', 'first_name' => 'New',
        'middle_name' => '', 'last_name' => 'Student', 'contact_number' => '', 'student_no' => '2026-9001', 'department_id' => '', 'course' => '', 'year_level' => '']);
    $u = $db->fetch('SELECT * FROM users WHERE id = :id', ['id' => $r['user_id']]);
    ok($u['role'] === 'student' && (int) $u['is_admin'] === 0, 'registered account is a student, never staff/admin');
    eq('new.student@test.local', $u['email'], 'e-mail normalised to lower case');
    ok($u['password_hash'] !== 'Secur3!Pass' && password_verify('Secur3!Pass', $u['password_hash']), 'password stored as a hash only');
    eq('active', $u['status'], 'status active (approval not required by default)');
});

$T->test('2. Duplicate student registration is rejected', function () {
    $rules = ['student_no' => 'required|unique:student_profiles,student_no', 'email' => 'required|email|unique:users,email', 'username' => 'required|unique:users,username'];
    throws(fn () => Validator::validate(['student_no' => '2026-9001', 'email' => 'other@test.local', 'username' => 'other'], $rules), ValidationException::class, null, 'duplicate student ID');
    throws(fn () => Validator::validate(['student_no' => '2026-9002', 'email' => 'new.student@test.local', 'username' => 'other'], $rules), ValidationException::class, null, 'duplicate e-mail');
    throws(fn () => AuthService::register(['username' => 'newstudent', 'email' => 'x@test.local', 'password' => 'Secur3!Pass', 'first_name' => 'X', 'middle_name' => '',
        'last_name' => 'Y', 'contact_number' => '', 'student_no' => '2026-9003', 'department_id' => '', 'course' => '', 'year_level' => '']), PDOException::class, null, 'database unique index also blocks duplicate username');
});

$T->test('Password policy rejects weak passwords', function () {
    throws(fn () => Validator::validate(['p' => 'password', 'p_confirmation' => 'password'], ['p' => 'password|confirmed']), ValidationException::class);
    throws(fn () => Validator::validate(['p' => 'Abcdef1!', 'p_confirmation' => 'Abcdef1?'], ['p' => 'password|confirmed']), ValidationException::class, null, 'confirmation mismatch');
    Validator::validate(['p' => 'Abcdef1!', 'p_confirmation' => 'Abcdef1!'], ['p' => 'password|confirmed']);
    ok(true);
});

$T->test('5. An administrator can create a librarian account', function () use ($db) {
    $id = UserService::createStaff(['username' => 'libby', 'email' => 'libby@test.local', 'password' => 'L1brarian!Pass', 'first_name' => 'Libby',
        'last_name' => 'Rian', 'employee_no' => 'T-LIB', 'is_admin' => 0]);
    $u = $db->fetch('SELECT u.*, lp.employee_no FROM users u JOIN librarian_profiles lp ON lp.user_id = u.id WHERE u.id = :id', ['id' => $id]);
    ok($u['role'] === 'staff' && (int) $u['is_admin'] === 0 && $u['employee_no'] === 'T-LIB', 'librarian created with staff role, not admin');
    ok((int) $db->fetchColumn("SELECT COUNT(*) FROM audit_logs WHERE action = 'staff.create' AND entity_id = :id", ['id' => $id]) === 1, 'audited');
});

$T->test('Last active administrator cannot be deactivated', function () use ($db, $admin) {
    Auth::actAs($db->fetch("SELECT * FROM users WHERE username = 'libby'"));
    throws(fn () => UserService::setStatus((int) $admin['id'], 'suspended', 'test'), BusinessException::class, 'administrator');
    Auth::actAs($admin);
});

// ==================================================================== catalogue
$T->section('Catalogue & inventory');
$book = null;
$T->test('6. An administrator adds a new book title', function () use ($db, &$book) {
    $ct = (int) $db->fetchColumn("SELECT id FROM collection_types WHERE code = 'GEN'");
    $id = CatalogService::saveBook(['isbn' => '978-0-13-595705-9', 'title' => 'The Pragmatic Programmer', 'subtitle' => 'Your journey to mastery',
        'authors' => 'David Thomas; Andrew Hunt', 'publisher' => 'Addison-Wesley', 'publication_year' => '2019', 'edition' => '2nd', 'category_id' => '',
        'collection_type_id' => $ct, 'language' => 'English', 'call_number' => 'QA76.6 .H857', 'description' => '', 'pages' => '352',
        'acquisition_source' => 'purchase', 'subjects' => 'Programming; Software craftsmanship', 'tags' => 'classic', 'holds_allowed' => 1]);
    $book = $db->fetch('SELECT * FROM books WHERE id = :id', ['id' => $id]);
    eq('9780135957059', $book['isbn'], 'ISBN normalised (hyphens removed)');
    eq('David Thomas, Andrew Hunt', CatalogService::authorsOf($id), 'authors stored in order');
    throws(fn () => CatalogService::saveBook(['isbn' => '9780135957059', 'title' => 'Dup', 'subtitle' => '', 'authors' => 'X', 'publisher' => '', 'publication_year' => '',
        'edition' => '', 'category_id' => '', 'collection_type_id' => $ct, 'language' => '', 'call_number' => '', 'description' => '', 'pages' => '',
        'acquisition_source' => '', 'holds_allowed' => 1]), BusinessException::class, 'ISBN', 'duplicate ISBN rejected');
    throws(fn () => Validator::validate(['isbn' => '9780135957058'], ['isbn' => 'isbn']), ValidationException::class, null, 'bad ISBN checksum rejected');
});

$copies = [];
$T->test('7. An administrator adds multiple physical copies', function () use ($db, &$book, &$copies, $copyStatus) {
    $copies = CatalogService::addCopies((int) $book['id'], 3, ['location_id' => '', 'shelf' => 'A-1', 'acquisition_date' => '', 'acquisition_cost' => '2500.00', 'condition' => 'new', 'notes' => '']);
    eq(3, count($copies), 'three copies created');
    $rows = $db->fetchAll('SELECT * FROM book_copies WHERE book_id = :b', ['b' => $book['id']]);
    eq(3, count(array_unique(array_column($rows, 'barcode'))), 'unique barcodes');
    eq(3, count(array_unique(array_column($rows, 'accession_no'))), 'unique accession numbers');
    foreach ($copies as $c) {
        eq('available', $copyStatus($c));
    }
    throws(fn () => CatalogService::addCopies((int) $book['id'], 1, ['barcode' => $rows[0]['barcode'], 'location_id' => '', 'shelf' => '', 'acquisition_date' => '',
        'acquisition_cost' => '', 'condition' => 'new', 'notes' => '']), BusinessException::class, 'already in use', 'duplicate barcode rejected');
});

$T->test('8. A student searches for a book', function () use ($db, &$book) {
    foreach (['pragmatic', 'Andrew Hunt', '9780135957059', 'craftsmanship'] as $q) {
        [$sql, , $p] = CatalogService::searchQuery(['q' => $q]);
        ok(in_array((int) $book['id'], array_map('intval', array_column($db->fetchAll($sql, $p), 'id')), true), "found by \"$q\"");
    }
    [$sql, , $p] = CatalogService::searchQuery(['q' => 'zzzz-no-such-book']);
    eq(0, count($db->fetchAll($sql, $p)), 'no false matches');
    ok(count(CatalogService::suggest('Prag')) >= 1, 'autocomplete suggests the title');
});

// ==================================================================== borrowing
$T->section('Borrowing, renewals, returns');
$s1 = $mkStudent('2026-0101', 'Bea');
$s2 = $mkStudent('2026-0102', 'Carl');
$s3 = $mkStudent('2026-0103', 'Dina');
$reqId = 0;
$loanId = 0;

$T->test('9. A student submits a borrowing request', function () use ($db, $s1, &$book, &$reqId, $asUser, $asStaff) {
    $asUser($s1);
    $reqId = CirculationService::request((int) $s1['id'], (int) $book['id'], 'For CS101');
    eq('pending', $db->fetchColumn('SELECT status FROM borrowing_requests WHERE id = :id', ['id' => $reqId]));
    throws(fn () => CirculationService::request((int) $s1['id'], (int) $book['id']), BusinessException::class, 'already', 'second active request for same title blocked');
    $asStaff();
});

$T->test('Reference items cannot be requested or checked out', function () use ($s1, $newBook, $db) {
    $ref = $newBook('Encyclopedia of Testing', 1, 'REF');
    throws(fn () => CirculationService::request((int) $s1['id'], $ref['id']), BusinessException::class, 'in-library use');
    $barcode = $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $ref['copies'][0]]);
    throws(fn () => CirculationService::directCheckout($s1['student_no'], $barcode), BusinessException::class, null, 'desk checkout of reference item refused');
});

$T->test('10. An administrator approves a borrowing request', function () use ($db, &$reqId, $copyStatus) {
    CirculationService::approve($reqId, null, 'OK');
    $r = $db->fetch('SELECT * FROM borrowing_requests WHERE id = :id', ['id' => $reqId]);
    eq('approved', $r['status']);
    ok($r['copy_id'] !== null, 'a specific copy is allocated');
    eq('requested', $copyStatus((int) $r['copy_id']), 'allocated copy set aside (not checked out yet)');
    eq(0, (int) $db->fetchColumn('SELECT COUNT(*) FROM loans WHERE request_id = :r', ['r' => $reqId]), 'approval does not create a loan');
    ok((int) $db->fetchColumn("SELECT COUNT(*) FROM notifications WHERE user_id = :u AND type = 'request'", ['u' => $r['user_id']]) >= 1, 'student notified');
});

$T->test('11. A librarian checks out the physical book', function () use ($db, &$reqId, &$loanId, $copyStatus) {
    $loanId = CirculationService::checkoutRequest($reqId);
    $l = $db->fetch('SELECT * FROM loans WHERE id = :id', ['id' => $loanId]);
    eq('borrowed', $copyStatus((int) $l['copy_id']));
    eq('2026-11-16 17:00:00', $l['due_at'], 'due = 7 days (default rule) at the configured due time');
    eq('5.00', $l['fine_per_day'], 'rule terms snapshotted on the loan');
    eq('checked_out', $db->fetchColumn('SELECT status FROM borrowing_requests WHERE id = :id', ['id' => $reqId]));
    throws(fn () => CirculationService::checkoutRequest($reqId), BusinessException::class, null, 'cannot check out the same request twice');
});

$T->test('Due date skips holidays and closed days', function () {
    // From Mon 23 Nov + 7 days = Mon 30 Nov (Bonifacio Day holiday) → Tue 1 Dec.
    eq('2026-12-01', PolicyService::dueDate(new DateTimeImmutable('2026-11-23 10:00'), 7)->format('Y-m-d'));
    // From Sat 14 Nov + 1 day = Sun 15 Nov (closed) → Mon 16 Nov.
    eq('2026-11-16', PolicyService::dueDate(new DateTimeImmutable('2026-11-14 10:00'), 1)->format('Y-m-d'));
});

$T->test('12. A student views the borrowed book and due date', function () use ($s1, &$loanId, &$book) {
    $d = DashboardService::student((int) $s1['id']);
    eq(1, $d['borrowed']);
    eq((int) $loanId, (int) $d['loans'][0]['id']);
    eq($book['title'], $d['loans'][0]['title']);
    eq('2026-11-16 17:00:00', $d['loans'][0]['due_at']);
});

$T->test('13. A student requests a renewal', function () use ($db, $s1, &$loanId, $asUser, $asStaff) {
    $asUser($s1);
    $due = CirculationService::renew($loanId, (int) $s1['id'], false);
    eq('2026-11-23 17:00:00', (string) $db->fetchColumn('SELECT due_at FROM loans WHERE id = :id', ['id' => $loanId]), 'extended by 7 days');
    ok(str_starts_with($due, '2026-11-23'), 'new due date returned');
    eq(1, (int) $db->fetchColumn('SELECT COUNT(*) FROM loan_renewals WHERE loan_id = :l', ['l' => $loanId]), 'renewal history recorded');
    throws(fn () => CirculationService::renew($loanId, (int) $s1['id'], false), BusinessException::class, 'limit', 'renewal limit enforced');
    throws(fn () => CirculationService::renew($loanId, (int) $s1['id'] + 999, false), BusinessException::class, null, 'cannot renew someone else\'s loan');
    $asStaff();
    throws(fn () => CirculationService::renew($loanId, (int) Auth::id(), true, true, ''), BusinessException::class, 'reason', 'staff override needs a reason');
});

$T->test('14. A librarian processes a book return (on time, no fine)', function () use ($db, &$loanId, $copyStatus, $at) {
    $at('2026-11-20 09:00:00');
    $r = CirculationService::returnLoan($loanId, 'good');
    eq(0, $r['fine_cents']);
    $l = $db->fetch('SELECT * FROM loans WHERE id = :id', ['id' => $loanId]);
    eq('returned', $l['status']);
    ok($l['open_copy_id'] === null, 'copy released from the open-loan index');
    eq('available', $copyStatus((int) $l['copy_id']));
    throws(fn () => CirculationService::returnLoan($loanId), BusinessException::class, 'not open', 'double return rejected');
});

$odLoan = 0;
$T->test('15. The system identifies an overdue book', function () use ($db, $s2, &$book, &$odLoan, $copyStatus, $at) {
    $at('2026-11-09 10:00:00');
    $barcode = $db->fetchColumn("SELECT barcode FROM book_copies WHERE book_id = :b AND status = 'available' LIMIT 1", ['b' => $book['id']]);
    $odLoan = CirculationService::directCheckout($s2['student_no'], $barcode);
    $at('2026-11-23 10:00:00'); // due Mon 16 Nov 17:00
    $res = CirculationService::processOverdues();
    $l = $db->fetch('SELECT * FROM loans WHERE id = :id', ['id' => $odLoan]);
    eq('overdue', $l['status']);
    eq('overdue', $copyStatus((int) $l['copy_id']));
    ok($res['marked'] >= 1, 'reported by the job');
});

$T->test('16. The system calculates the applicable fine', function () use ($db, &$odLoan, $fineOf, $at) {
    // 17–23 Nov = 7 calendar days; Sunday 22 Nov closed → 6 chargeable days; 6 > grace 1 → 6 × ₱5 = ₱30.
    $f = $fineOf($odLoan);
    eq('30.00', $f['amount']);
    eq('accruing', $f['status']);
    eq(6, (int) $f['days_late']);
    $at('2026-11-24 10:00:00');
    CirculationService::processOverdues();
    eq('35.00', $fineOf($odLoan)['amount'], 'fine keeps accruing daily in the same row');
    eq(1, (int) $db->fetchColumn("SELECT COUNT(*) FROM fines WHERE loan_id = :l AND fine_type = 'overdue'", ['l' => $odLoan]), 'never a second overdue fine');
    $r = CirculationService::returnLoan($odLoan, 'good');
    eq(3500, $r['fine_cents']);
    $f = $fineOf($odLoan);
    eq('unpaid', $f['status']);
    eq(1, (int) $f['is_final'], 'fine frozen on return');
});

$T->test('Fine rules: grace period and maximum cap', function () {
    $loan = ['due_at' => '2026-11-16 17:00:00', 'grace_days' => 1, 'fine_per_day' => '5.00', 'max_fine' => '200.00'];
    eq([0, 1], PolicyService::overdueFineCents($loan, new DateTimeImmutable('2026-11-17 12:00')), 'within grace → no charge');
    eq([1000, 2], PolicyService::overdueFineCents($loan, new DateTimeImmutable('2026-11-18 12:00')), 'past grace → every late day charged');
    [$cents] = PolicyService::overdueFineCents($loan, new DateTimeImmutable('2027-03-01 12:00'));
    eq(20000, $cents, 'capped at max fine ₱200');
    [$cents] = PolicyService::overdueFineCents($loan, new DateTimeImmutable('2027-03-01 12:00'), '120.00');
    eq(12000, $cents, 'capped at item cost when that is lower');
});

$T->test('Lost item: replacement cost + processing fee, copy marked lost', function () use ($db, $s3, $newBook, $copyStatus, $fineOf, $at) {
    $at('2026-11-24 10:00:00');
    $b = $newBook('Lost Horizons', 1, 'GEN', '800.00');
    $bc = $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $b['copies'][0]]);
    $l = CirculationService::directCheckout($s3['student_no'], $bc);
    CirculationService::markLost($l, 'Reported lost');
    eq('lost', $copyStatus($b['copies'][0]));
    eq('850.00', $fineOf($l, 'lost')['amount'], '₱800 cost + ₱50 fee');
    CatalogService::setCopyStatus($b['copies'][0], 'available', 'Found in drop box');
    eq('available', $copyStatus($b['copies'][0]), 'found copy returns to circulation');
});

// ==================================================================== holds
$T->section('Reservations (holds)');
$single = null;
$T->test('17. A student reserves an unavailable book', function () use ($db, $s1, $s2, $s3, $newBook, &$single, $at) {
    $at('2026-11-24 10:00:00');
    $single = $newBook('Only One Copy', 1);
    throws(fn () => HoldService::place((int) $s2['id'], $single['id']), BusinessException::class, 'available', 'cannot reserve while a copy is on the shelf');
    $bc = $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $single['copies'][0]]);
    $single['loan'] = CirculationService::directCheckout($s1['student_no'], $bc);
    $h2 = HoldService::place((int) $s2['id'], $single['id']);
    $at('2026-11-24 10:05:00');
    $h3 = HoldService::place((int) $s3['id'], $single['id']);
    $single['holds'] = [$h2, $h3];
    eq(1, HoldService::position($h2));
    eq(2, HoldService::position($h3));
    throws(fn () => HoldService::place((int) $s2['id'], $single['id']), BusinessException::class, 'already', 'duplicate reservation blocked');
    throws(fn () => HoldService::place((int) $s1['id'], $single['id']), BusinessException::class, null, 'borrower holding the copy cannot reserve it');
});

$T->test('Renewal is refused while others are waiting', function () use ($s1, &$single) {
    throws(fn () => CirculationService::renew($single['loan'], (int) $s1['id'], false), BusinessException::class, 'reserv');
});

$T->test('18. A librarian processes the reservation queue (FIFO, expiry, next in line)', function () use ($db, $s2, $s3, &$single, $copyStatus, $at) {
    $at('2026-11-25 10:00:00');
    $r = CirculationService::returnLoan($single['loan'], 'good');
    [$h2, $h3] = $single['holds'];
    eq($h2, $r['hold_id'], 'returned copy captured for the first in the queue');
    eq('reserved', $copyStatus($single['copies'][0]));
    eq('ready_for_pickup', $db->fetchColumn('SELECT status FROM reservations WHERE id = :id', ['id' => $h2]));
    eq(1, HoldService::position($h3), 'next borrower moves up');
    // Someone else cannot take the reserved copy at the desk.
    $bc = $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $single['copies'][0]]);
    throws(fn () => CirculationService::directCheckout($s3['student_no'], $bc), BusinessException::class, 'hold shelf');
    // Pickup window passes → expires → copy goes to the next borrower.
    $at('2026-12-05 10:00:00');
    eq(1, HoldService::expireOverduepickups());
    eq('expired', $db->fetchColumn('SELECT status FROM reservations WHERE id = :id', ['id' => $h2]));
    eq('ready_for_pickup', $db->fetchColumn('SELECT status FROM reservations WHERE id = :id', ['id' => $h3]));
    $loan = CirculationService::directCheckout($s3['student_no'], $bc);
    eq('fulfilled', $db->fetchColumn('SELECT status FROM reservations WHERE id = :id', ['id' => $h3]));
    CirculationService::returnLoan($loan, 'good');
    eq('available', $copyStatus($single['copies'][0]), 'no one waiting → back on the shelf');
});

// ==================================================================== appointments
$T->section('Appointments');
$T->test('19. A student books an appointment', function () use ($db, $s1, $at) {
    $at('2026-11-24 10:00:00');
    $svc = (int) $db->fetchColumn("SELECT id FROM appointment_services WHERE name LIKE 'Research%' LIMIT 1") ?: (int) $db->fetchColumn('SELECT MIN(id) FROM appointment_services');
    $date = '2026-11-25'; // Wednesday (research consultations run Mon/Wed/Fri)
    $slots = AppointmentService::slots($svc, $date, (int) $s1['id']);
    ok(count($slots) > 0, 'slots offered on an open weekday');
    $id = AppointmentService::book((int) $s1['id'], $svc, $slots[0]['start'], null, 'Thesis help');
    ok(in_array($db->fetchColumn('SELECT status FROM appointments WHERE id = :id', ['id' => $id]), ['pending', 'confirmed'], true));
    eq([], AppointmentService::slots($svc, '2026-11-30', (int) $s1['id']), 'no slots on a holiday');
    throws(fn () => AppointmentService::book((int) $s1['id'], $svc, '2026-11-23 09:00:00'), BusinessException::class, 'past', 'cannot book in the past');
    $GLOBALS['apptSvc'] = $svc;
    $GLOBALS['apptStart'] = $slots[0]['start'];
});

$T->test('20. The system prevents appointment conflicts', function () use ($db, $s1, $s2) {
    $svc = $GLOBALS['apptSvc'];
    $start = $GLOBALS['apptStart'];
    $res = $db->fetchAll('SELECT * FROM appointment_resources WHERE service_id = :s AND is_active = 1', ['s' => $svc]);
    $capacity = array_sum(array_map(fn ($r) => (int) $r['is_exclusive'] ? 1 : (int) $r['capacity'], $res));
    // Fill the remaining capacity, then one more must fail.
    $students = [];
    for ($i = 1; $i < $capacity; $i++) {
        $students[] = $s = $GLOBALS['mkStudent']('2026-08' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'Appt' . $i);
        AppointmentService::book((int) $s['id'], $svc, $start);
    }
    throws(fn () => AppointmentService::book((int) $s2['id'], $svc, $start), BusinessException::class, 'not available', 'fully booked slot refused');
    throws(fn () => AppointmentService::book((int) $s1['id'], $svc, $start), BusinessException::class, null, 'same student cannot double-book');
    $slots = AppointmentService::slots($svc, substr($start, 0, 10), (int) $s2['id']);
    ok(!in_array($start, array_column($slots, 'start'), true), 'full slot no longer offered');
});
// ==================================================================== fines & payments
$T->section('Fines & payments');
$T->test('21. A librarian records a partial fine payment', function () use ($db, $s2, &$odLoan, $fineOf) {
    $f = $fineOf($odLoan); // ₱35 unpaid
    $pid = PaymentService::record((int) $s2['id'], 1500, 'cash');
    $p = $db->fetch('SELECT * FROM payments WHERE id = :id', ['id' => $pid]);
    ok((bool) preg_match('/^OR-2026-\d{6}$/', $p['receipt_no']), 'official receipt number issued');
    $f = $fineOf($odLoan);
    eq('15.00', $f['amount_paid']);
    eq('partially_paid', $f['status']);
    eq(2000, FineService::outstandingCents((int) $s2['id']), '₱20 still owed');
    throws(fn () => PaymentService::record((int) $s2['id'], 5000, 'cash'), BusinessException::class, 'exceeds', 'overpayment rejected');
    throws(fn () => PaymentService::record((int) $s2['id'], 500, 'gcash'), BusinessException::class, 'reference', 'non-cash needs a reference');
    throws(fn () => PaymentService::record((int) $s2['id'], 0, 'cash'), BusinessException::class, null, 'zero payment rejected');
    ok(strlen(DocumentService::paymentReceipt($pid)) > 500 && str_starts_with(DocumentService::paymentReceipt($pid), '%PDF'), 'printable PDF receipt');
    // Reversal re-opens the balance.
    PaymentService::reverse($pid, 'Test reversal');
    eq('0.00', $fineOf($odLoan)['amount_paid']);
    eq('unpaid', $fineOf($odLoan)['status']);
    PaymentService::record((int) $s2['id'], 3500, 'cash');
    eq('paid', $fineOf($odLoan)['status'], 'full payment closes the fine');
});

$T->test('Waivers and disputes', function () use ($db, $s3, $asUser, $asStaff) {
    $fid = FineService::manualCharge((int) $s3['id'], 'violation', 4000, 'Food in reading room');
    throws(fn () => FineService::waive($fid, null, ''), BusinessException::class, 'reason');
    FineService::waive($fid, 1000, 'First offence');
    $f = $db->fetch('SELECT * FROM fines WHERE id = :id', ['id' => $fid]);
    eq('10.00', $f['amount_waived']);
    $asUser($s3);
    $did = FineService::openDispute((int) $s3['id'], $fid, 'I was not in the library that day.');
    eq('disputed', $db->fetchColumn('SELECT status FROM fines WHERE id = :id', ['id' => $fid]));
    $asStaff();
    throws(fn () => PaymentService::record((int) $s3['id'], 3000, 'cash', null, [$fid]), BusinessException::class, null, 'disputed fine cannot be collected');
    FineService::resolveDispute($did, 'accepted', 'CCTV confirms', null);
    eq('waived', $db->fetchColumn('SELECT status FROM fines WHERE id = :id', ['id' => $fid]), 'accepted dispute waives the balance');
});

// ==================================================================== reports, archive, suspension
$T->section('Reports, archiving, account status');
$T->test('22. A librarian generates a transaction report', function () use ($db) {
    $r = ReportService::run('loans', []);
    eq((int) $db->fetchColumn('SELECT COUNT(*) FROM loans'), count($r['rows']), 'report rows = actual loans in the database');
    $p = ReportService::run('payments', ['status' => 'posted']);
    eq((int) $db->fetchColumn("SELECT COUNT(*) FROM payments WHERE status = 'posted'"), count($p['rows']));
    ok(str_starts_with(DocumentService::report($r, []), '%PDF'), 'PDF export');
    ok(str_contains(\App\Core\Csv::build($r['headers'], $r['rows']), 'Pragmatic'), 'CSV export contains real data');
    foreach (ReportService::GROUPS as $items) {
        foreach (array_keys($items) as $k) {
            ReportService::run($k, ['from' => '2026-01-01', 'to' => '2026-12-31']);
        }
    }
    ok(true, 'all ' . array_sum(array_map('count', ReportService::GROUPS)) . ' reports run');
});

$T->test('23. An administrator archives a book without destroying its history', function () use ($db, &$book, $s1, $copyStatus) {
    $bc = $db->fetchColumn("SELECT barcode FROM book_copies WHERE book_id = :b AND status = 'available' LIMIT 1", ['b' => $book['id']]);
    $l = CirculationService::directCheckout($s1['student_no'], $bc);
    throws(fn () => CatalogService::archiveBook((int) $book['id'], 'Weeded'), BusinessException::class, 'borrowed', 'cannot archive while a copy is out');
    CirculationService::returnLoan($l, 'good');
    $loansBefore = (int) $db->fetchColumn('SELECT COUNT(*) FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE c.book_id = :b', ['b' => $book['id']]);
    CatalogService::archiveBook((int) $book['id'], 'Weeded');
    eq('archived', $db->fetchColumn('SELECT status FROM books WHERE id = :id', ['id' => $book['id']]));
    eq($loansBefore, (int) $db->fetchColumn('SELECT COUNT(*) FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE c.book_id = :b', ['b' => $book['id']]), 'loan history kept');
    [$sql, , $p] = CatalogService::searchQuery(['q' => 'Pragmatic']);
    eq(0, count($db->fetchAll($sql, $p)), 'hidden from public catalogue');
    throws(fn () => CirculationService::request((int) $s1['id'], (int) $book['id']), BusinessException::class, null, 'archived titles cannot be requested');
    CatalogService::restoreBook((int) $book['id']);
    eq('active', $db->fetchColumn('SELECT status FROM books WHERE id = :id', ['id' => $book['id']]), 'restorable');
});

$T->test('24. A suspended user cannot make new borrowing requests', function () use ($s3, &$book) {
    UserService::setStatus((int) $s3['id'], 'suspended', 'Unpaid fines');
    throws(fn () => CirculationService::request((int) $s3['id'], (int) $book['id']), BusinessException::class, 'suspended');
    throws(fn () => HoldService::place((int) $s3['id'], (int) $book['id']), BusinessException::class);
    throws(fn () => AppointmentService::book((int) $s3['id'], $GLOBALS['apptSvc'], '2026-12-03 09:00:00'), BusinessException::class, 'suspended');
    throws(fn () => UserService::deleteIfNoHistory((int) $s3['id']), BusinessException::class, 'history', 'user with transactions cannot be deleted');
    UserService::setStatus((int) $s3['id'], 'active');
});

$T->test('Limits: borrowing limit and fine threshold block new requests', function () use ($db, $mkStudent, $newBook) {
    $u = $mkStudent('2026-0199', 'Limit');
    for ($i = 1; $i <= 3; $i++) {
        $b = $newBook("Limit Book $i", 1);
        CirculationService::directCheckout($u['student_no'], (string) $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $b['copies'][0]]));
    }
    $b4 = $newBook('Limit Book 4', 1);
    throws(fn () => CirculationService::request((int) $u['id'], $b4['id']), BusinessException::class, 'limit', 'max 3 items');
    $u2 = $mkStudent('2026-0198', 'Owes');
    FineService::manualCharge((int) $u2['id'], 'other', 15000, 'Test');
    throws(fn () => CirculationService::request((int) $u2['id'], $b4['id']), BusinessException::class, 'fines', 'fines above ₱100 block borrowing');
});

$T->test('Copy status rules: borrowed copy cannot be archived/changed by hand', function () use ($db, $mkStudent, $newBook) {
    $u = $mkStudent('2026-0197', 'Status');
    $b = $newBook('Status Book', 1);
    CirculationService::directCheckout($u['student_no'], (string) $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $b['copies'][0]]));
    throws(fn () => CatalogService::setCopyStatus($b['copies'][0], 'archived', 'x'), BusinessException::class, 'cannot be changed');
    throws(fn () => CopyStatusService::change($b['copies'][0], 'discarded', 'x'), BusinessException::class);
});

// ==================================================================== concurrency
$T->section('Concurrency & integrity');
$T->test('25. Two students cannot simultaneously receive the same physical copy', function () use ($db, $mkStudent, $newBook, $base, $testDb) {
    $b = $newBook('Race Condition Handbook', 1);
    $bc = (string) $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $b['copies'][0]]);
    $a = $mkStudent('2026-0301', 'Racer');
    $c = $mkStudent('2026-0302', 'Chaser');
    $go = microtime(true) + 1.5;
    $procs = [];
    foreach ([$a, $c] as $u) {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/race_worker.php') . ' ' . escapeshellarg($u['student_no']) . ' ' . escapeshellarg($bc) . ' ' . $go . ' ' . escapeshellarg(Clock::nowSql());
        $procs[] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $base, ['DB_DATABASE' => $testDb] + getenv());
        $GLOBALS['racePipes'][] = $pipes;
    }
    $out = [];
    foreach ($procs as $i => $p) {
        $out[] = trim(stream_get_contents($GLOBALS['racePipes'][$i][1]) . stream_get_contents($GLOBALS['racePipes'][$i][2]));
        proc_close($p);
    }
    $ok = count(array_filter($out, fn ($o) => str_starts_with($o, 'OK')));
    eq(1, $ok, 'exactly one checkout succeeded: ' . implode(' | ', $out));
    eq(1, (int) $db->fetchColumn('SELECT COUNT(*) FROM loans WHERE copy_id = :c', ['c' => $b['copies'][0]]), 'exactly one loan row');
});

$T->test('Database constraint: a copy can never have two open loans', function () use ($db, $mkStudent, $newBook) {
    $b = $newBook('Constraint Book', 1);
    $u = $mkStudent('2026-0303', 'Const');
    CirculationService::directCheckout($u['student_no'], (string) $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $b['copies'][0]]));
    throws(fn () => $db->insert('loans', ['user_id' => $u['id'], 'copy_id' => $b['copies'][0], 'open_copy_id' => $b['copies'][0], 'checked_out_at' => Clock::nowSql(),
        'due_at' => Clock::nowSql(), 'status' => 'borrowed', 'fine_per_day' => 0, 'grace_days' => 0, 'max_renewals' => 0, 'renewal_days' => 0, 'created_at' => Clock::nowSql()]), PDOException::class);
});

$T->test('26. Unauthorized users cannot access sensitive records (service level)', function () use ($db, $s1, $s2) {
    $pid = (int) $db->fetchColumn('SELECT id FROM payments WHERE user_id = :u LIMIT 1', ['u' => $s2['id']]);
    throws(fn () => DocumentService::paymentReceipt($pid, (int) $s1['id']), HttpException::class, null, 'other student\'s receipt → 404');
    $did = (int) $db->fetchColumn('SELECT id FROM fine_disputes LIMIT 1');
    throws(fn () => FineService::withdrawDispute((int) $s1['id'], $did), BusinessException::class, null, 'cannot withdraw someone else\'s dispute');
    $rid = (int) $db->fetchColumn('SELECT id FROM borrowing_requests WHERE user_id <> :u LIMIT 1', ['u' => $s1['id']]);
    throws(fn () => CirculationService::cancel($rid, (int) $s1['id']), BusinessException::class, null, 'cannot cancel someone else\'s request');
});

$T->test('27. The dashboard reflects actual transaction changes', function () use ($db, $mkStudent, $newBook) {
    $before = DashboardService::admin();
    $u = $mkStudent('2026-0401', 'Dash');
    $b = $newBook('Dashboard Book', 1);
    $l = CirculationService::directCheckout($u['student_no'], (string) $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $b['copies'][0]]));
    $mid = DashboardService::admin();
    eq($before['tx']['borrowed'] + 1, $mid['tx']['borrowed'], 'borrowed count +1');
    eq($before['books']['titles'] + 1, $mid['books']['titles'], 'titles +1');
    eq($before['users']['students'] + 1, $mid['users']['students'], 'students +1');
    FineService::manualCharge((int) $u['id'], 'other', 2500, 'Dashboard test');
    PaymentService::record((int) $u['id'], 2500, 'cash');
    $after = DashboardService::admin();
    eq(Money::toCents($mid['money']['collected']) + 2500, Money::toCents($after['money']['collected']), 'collections +₱25');
    CirculationService::returnLoan($l);
    eq($before['tx']['borrowed'], DashboardService::admin()['tx']['borrowed'], 'back after return');
});

$T->test('28. Automated processes do not duplicate fines or notifications', function () use ($db, $mkStudent, $newBook, $at) {
    $at('2026-12-01 10:00:00');
    $u = $mkStudent('2026-0501', 'Cron');
    $b = $newBook('Cron Book', 1);
    $l = CirculationService::directCheckout($u['student_no'], (string) $db->fetchColumn('SELECT barcode FROM book_copies WHERE id = :id', ['id' => $b['copies'][0]]));
    $at('2026-12-15 10:00:00');
    SchedulerService::runAll('test');
    $snap = fn () => [
        (int) $db->fetchColumn('SELECT COUNT(*) FROM fines'),
        (string) $db->fetchColumn('SELECT COALESCE(SUM(amount),0) FROM fines'),
        (int) $db->fetchColumn('SELECT COUNT(*) FROM notifications'),
    ];
    $first = $snap();
    SchedulerService::runAll('test');
    SchedulerService::runAll('test');
    eq($first, $snap(), 'second and third runs change nothing');
    ok($db->fetch("SELECT * FROM fines WHERE loan_id = :l AND fine_type = 'overdue'", ['l' => $l]) !== null, 'overdue fine exists once');
    $at('2026-12-16 10:00:00');
    SchedulerService::runAll('test');
    $f = $db->fetch("SELECT * FROM fines WHERE loan_id = :l AND fine_type = 'overdue'", ['l' => $l]);
    ok(Money::toCents($f['amount']) > 0, 'next day the same fine row grows: ' . $f['amount']);
    eq(1, (int) $db->fetchColumn("SELECT COUNT(*) FROM fines WHERE loan_id = :l AND fine_type = 'overdue'", ['l' => $l]));
});

$T->test('Backup can be created and restored', function () use ($db) {
    $file = BackupService::create();
    ok(is_file($file) && filesize($file) > 1000, 'backup file written outside the web root');
    $count = (int) $db->fetchColumn('SELECT COUNT(*) FROM books');
    $db->query("DELETE FROM announcements");
    BackupService::restore($file);
    Database::setInstance(null);
    eq($count, (int) Database::get()->fetchColumn('SELECT COUNT(*) FROM books'), 'data intact after restore');
    ok((int) Database::get()->fetchColumn('SELECT COUNT(*) FROM announcements') > 0, 'deleted rows restored');
    throws(fn () => BackupService::path('../../.env'), BusinessException::class, null, 'path traversal refused');
    foreach (BackupService::list() as $b) {
        BackupService::delete($b['name']); // keep the test run tidy
    }
});

Clock::freeze(null);

// ==================================================================== HTTP: access control, CSRF, IDOR, throttling
if (!isset($opts['no-http'])) {
    require __DIR__ . '/http_tests.php';
}

exit($T->finish($base . '/storage/logs/test-results.json'));
