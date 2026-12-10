<?php
declare(strict_types=1);

use App\Controllers\Admin;
use App\Controllers\Site as Pub;
use App\Controllers\Student;
use App\Core\Router;

return static function (Router $r): void {
    // ---------------------------------------------------------------- public
    $r->get('/', [Pub\HomeController::class, 'index']);
    $r->get('/catalog', [Pub\CatalogController::class, 'index']);
    $r->get('/catalog/{id}', [Pub\CatalogController::class, 'show']);
    $r->get('/api/suggest', [Pub\CatalogController::class, 'suggest']);
    $r->get('/page/{slug}', [Pub\HomeController::class, 'page']);
    $r->get('/faq', [Pub\HomeController::class, 'faq']);
    $r->get('/news', [Pub\HomeController::class, 'news']);

    $r->group('', 'guest', function (Router $r) {
        $r->get('/login', [Pub\AuthController::class, 'loginForm']);
        $r->post('/login', [Pub\AuthController::class, 'login']);
        $r->get('/register', [Pub\AuthController::class, 'registerForm']);
        $r->post('/register', [Pub\AuthController::class, 'register']);
        $r->get('/forgot-password', [Pub\AuthController::class, 'forgotForm']);
        $r->post('/forgot-password', [Pub\AuthController::class, 'forgot']);
        $r->get('/reset-password', [Pub\AuthController::class, 'resetForm']);
        $r->post('/reset-password', [Pub\AuthController::class, 'reset']);
    });
    $r->get('/verify-email', [Pub\AuthController::class, 'verify']);
    $r->post('/logout', [Pub\AuthController::class, 'logout'], 'auth');
    $r->post('/email/resend', [Pub\AuthController::class, 'resendVerification'], 'auth');
    $r->get('/notifications', [Pub\NotificationController::class, 'index'], 'auth');
    $r->post('/notifications/read', [Pub\NotificationController::class, 'read'], 'auth');
    $r->get('/api/notifications', [Pub\NotificationController::class, 'feed'], 'auth');

    // ---------------------------------------------------------------- student
    $r->group('/student', 'student', function (Router $r) {
        $r->get('', [Student\DashboardController::class, 'index']);
        $r->get('/requests', [Student\CirculationController::class, 'requests']);
        $r->post('/requests', [Student\CirculationController::class, 'createRequest']);
        $r->post('/requests/{id}/cancel', [Student\CirculationController::class, 'cancelRequest']);
        $r->get('/loans', [Student\CirculationController::class, 'loans']);
        $r->post('/loans/{id}/renew', [Student\CirculationController::class, 'renew']);
        $r->get('/holds', [Student\CirculationController::class, 'holds']);
        $r->post('/holds', [Student\CirculationController::class, 'placeHold']);
        $r->post('/holds/{id}/cancel', [Student\CirculationController::class, 'cancelHold']);
        $r->get('/records.pdf', [Student\CirculationController::class, 'recordsPdf']);
        $r->get('/fines', [Student\FinesController::class, 'index']);
        $r->post('/fines/{id}/dispute', [Student\FinesController::class, 'dispute']);
        $r->post('/disputes/{id}/withdraw', [Student\FinesController::class, 'withdraw']);
        $r->get('/payments', [Student\FinesController::class, 'payments']);
        $r->get('/payments/{id}/receipt', [Student\FinesController::class, 'receipt']);
        $r->get('/appointments', [Student\AppointmentController::class, 'index']);
        $r->get('/appointments/book', [Student\AppointmentController::class, 'create']);
        $r->get('/api/slots', [Student\AppointmentController::class, 'slots']);
        $r->post('/appointments', [Student\AppointmentController::class, 'store']);
        $r->post('/appointments/{id}/cancel', [Student\AppointmentController::class, 'cancel']);
        $r->get('/appointments/{id}/reschedule', [Student\AppointmentController::class, 'rescheduleForm']);
        $r->post('/appointments/{id}/reschedule', [Student\AppointmentController::class, 'reschedule']);
        $r->get('/profile', [Student\ProfileController::class, 'index']);
        $r->post('/profile', [Student\ProfileController::class, 'update']);
        $r->post('/profile/password', [Student\ProfileController::class, 'password']);
        $r->post('/profile/preferences', [Student\ProfileController::class, 'preferences']);
    });

    // ---------------------------------------------------------------- staff
    $r->group('/admin', 'staff', function (Router $r) {
        $r->get('', [Admin\DashboardController::class, 'index']);
        $r->get('/profile', [Admin\ProfileController::class, 'index']);
        $r->post('/profile', [Admin\ProfileController::class, 'update']);
        $r->post('/profile/password', [Admin\ProfileController::class, 'password']);

        // Students
        $r->get('/students', [Admin\StudentController::class, 'index']);
        $r->get('/students/new', [Admin\StudentController::class, 'create']);
        $r->post('/students', [Admin\StudentController::class, 'store']);
        $r->get('/students/export', [Admin\StudentController::class, 'export']);
        $r->get('/students/{id}', [Admin\StudentController::class, 'show']);
        $r->get('/students/{id}/edit', [Admin\StudentController::class, 'edit']);
        $r->post('/students/{id}', [Admin\StudentController::class, 'update']);
        $r->post('/students/{id}/status', [Admin\StudentController::class, 'status']);
        $r->post('/students/{id}/reset-link', [Admin\StudentController::class, 'resetLink']);
        $r->post('/students/{id}/verify', [Admin\StudentController::class, 'verifyEmail']);
        $r->post('/students/{id}/delete', [Admin\StudentController::class, 'delete']);

        // Catalogue
        $r->get('/books', [Admin\BookController::class, 'index']);
        $r->get('/books/new', [Admin\BookController::class, 'create']);
        $r->post('/books', [Admin\BookController::class, 'store']);
        $r->get('/books/import', [Admin\BookController::class, 'importForm']);
        $r->post('/books/import', [Admin\BookController::class, 'import']);
        $r->get('/books/export', [Admin\BookController::class, 'export']);
        $r->get('/books/template', [Admin\BookController::class, 'template']);
        $r->get('/books/{id}', [Admin\BookController::class, 'show']);
        $r->get('/books/{id}/edit', [Admin\BookController::class, 'edit']);
        $r->post('/books/{id}', [Admin\BookController::class, 'update']);
        $r->post('/books/{id}/archive', [Admin\BookController::class, 'archive']);
        $r->post('/books/{id}/restore', [Admin\BookController::class, 'restore']);
        $r->post('/books/{id}/copies', [Admin\BookController::class, 'addCopies']);
        $r->post('/books/{id}/process-queue', [Admin\BookController::class, 'processQueue']);
        $r->get('/copies/{id}', [Admin\CopyController::class, 'show']);
        $r->post('/copies/{id}', [Admin\CopyController::class, 'update']);
        $r->post('/copies/{id}/status', [Admin\CopyController::class, 'status']);
        $r->get('/labels', [Admin\CopyController::class, 'labels']);
        $r->get('/barcode/{code}', [Admin\CopyController::class, 'barcode']);
        $r->get('/taxonomy', [Admin\TaxonomyController::class, 'index']);
        $r->post('/taxonomy/{type}', [Admin\TaxonomyController::class, 'save']);
        $r->post('/taxonomy/{type}/{id}/delete', [Admin\TaxonomyController::class, 'delete']);
        $r->get('/inventory', [Admin\InventoryController::class, 'index']);
        $r->get('/inventory/export', [Admin\InventoryController::class, 'export']);
        $r->get('/stocktake', [Admin\InventoryController::class, 'sessions']);
        $r->post('/stocktake', [Admin\InventoryController::class, 'open']);
        $r->get('/stocktake/{id}', [Admin\InventoryController::class, 'session']);
        $r->post('/stocktake/{id}/scan', [Admin\InventoryController::class, 'scan']);
        $r->post('/stocktake/{id}/close', [Admin\InventoryController::class, 'close']);

        // Circulation
        $r->get('/requests', [Admin\RequestController::class, 'index']);
        $r->post('/requests/{id}/approve', [Admin\RequestController::class, 'approve']);
        $r->post('/requests/{id}/reject', [Admin\RequestController::class, 'reject']);
        $r->post('/requests/{id}/ready', [Admin\RequestController::class, 'ready']);
        $r->post('/requests/{id}/checkout', [Admin\RequestController::class, 'checkout']);
        $r->get('/circulation', [Admin\CirculationController::class, 'desk']);
        $r->get('/api/patron', [Admin\CirculationController::class, 'patron']);
        $r->post('/circulation/checkout', [Admin\CirculationController::class, 'checkout']);
        $r->get('/returns', [Admin\CirculationController::class, 'returns']);
        $r->post('/returns', [Admin\CirculationController::class, 'processReturn']);
        $r->get('/loans', [Admin\CirculationController::class, 'loans']);
        $r->post('/loans/{id}/renew', [Admin\CirculationController::class, 'renew']);
        $r->post('/loans/{id}/lost', [Admin\CirculationController::class, 'lost']);
        $r->get('/loans/{id}/receipt', [Admin\CirculationController::class, 'receipt']);
        $r->get('/holds', [Admin\HoldController::class, 'index']);
        $r->post('/holds/{id}/cancel', [Admin\HoldController::class, 'cancel']);
        $r->post('/holds/{id}/checkout', [Admin\HoldController::class, 'checkout']);

        // Appointments
        $r->get('/appointments', [Admin\AppointmentController::class, 'index']);
        $r->get('/api/appointments', [Admin\AppointmentController::class, 'feed']);
        $r->post('/appointments/{id}/status', [Admin\AppointmentController::class, 'status']);
        $r->get('/appointment-services', [Admin\AppointmentController::class, 'services']);
        $r->post('/appointment-services', [Admin\AppointmentController::class, 'saveService']);
        $r->post('/appointment-services/{id}/schedules', [Admin\AppointmentController::class, 'saveSchedules']);
        $r->post('/appointment-services/{id}/resources', [Admin\AppointmentController::class, 'saveResource']);
        $r->post('/appointment-blackouts', [Admin\AppointmentController::class, 'blackout']);
        $r->post('/appointment-blackouts/{id}/delete', [Admin\AppointmentController::class, 'deleteBlackout']);

        // Fines & payments
        $r->get('/fines', [Admin\FineController::class, 'index']);
        $r->post('/fines/charge', [Admin\FineController::class, 'charge']);
        $r->post('/fines/{id}/waive', [Admin\FineController::class, 'waive']);
        $r->post('/fines/{id}/reverse', [Admin\FineController::class, 'reverse']);
        $r->get('/fines/disputes', [Admin\FineController::class, 'disputes']);
        $r->post('/disputes/{id}/resolve', [Admin\FineController::class, 'resolve']);
        $r->get('/payments', [Admin\FineController::class, 'payments']);
        $r->get('/payments/new', [Admin\FineController::class, 'newPayment']);
        $r->post('/payments', [Admin\FineController::class, 'storePayment']);
        $r->post('/payments/{id}/reverse', [Admin\FineController::class, 'reversePayment']);
        $r->get('/payments/{id}/receipt', [Admin\FineController::class, 'receipt']);

        // Reports
        $r->get('/reports', [Admin\ReportController::class, 'index']);
        $r->get('/reports/{key}', [Admin\ReportController::class, 'show']);

        // CMS
        $r->get('/announcements', [Admin\CmsController::class, 'announcements']);
        $r->post('/announcements', [Admin\CmsController::class, 'saveAnnouncement']);
        $r->post('/announcements/{id}/delete', [Admin\CmsController::class, 'deleteAnnouncement']);
        $r->get('/pages', [Admin\CmsController::class, 'pages']);
        $r->get('/pages/{id}/edit', [Admin\CmsController::class, 'editPage']);
        $r->post('/pages/{id}', [Admin\CmsController::class, 'savePage']);
        $r->post('/faqs', [Admin\CmsController::class, 'saveFaq']);
        $r->post('/faqs/{id}/delete', [Admin\CmsController::class, 'deleteFaq']);
        $r->get('/holidays', [Admin\SettingsController::class, 'holidays']);
        $r->post('/holidays', [Admin\SettingsController::class, 'saveHoliday']);
        $r->post('/holidays/{id}/delete', [Admin\SettingsController::class, 'deleteHoliday']);
        $r->get('/audit', [Admin\SystemController::class, 'audit']);
    });

    // ---------------------------------------------------------------- administrators only
    $r->group('/admin', 'admin', function (Router $r) {
        $r->get('/librarians', [Admin\LibrarianController::class, 'index']);
        $r->get('/librarians/new', [Admin\LibrarianController::class, 'create']);
        $r->post('/librarians', [Admin\LibrarianController::class, 'store']);
        $r->get('/librarians/{id}/edit', [Admin\LibrarianController::class, 'edit']);
        $r->post('/librarians/{id}', [Admin\LibrarianController::class, 'update']);
        $r->post('/librarians/{id}/status', [Admin\LibrarianController::class, 'status']);
        $r->post('/librarians/{id}/reset-link', [Admin\LibrarianController::class, 'resetLink']);
        $r->get('/settings', [Admin\SettingsController::class, 'index']);
        $r->post('/settings', [Admin\SettingsController::class, 'save']);
        $r->get('/rules', [Admin\SettingsController::class, 'rules']);
        $r->post('/rules', [Admin\SettingsController::class, 'saveRule']);
        $r->post('/rules/{id}/delete', [Admin\SettingsController::class, 'deleteRule']);
        $r->get('/system', [Admin\SystemController::class, 'index']);
        $r->post('/system/run', [Admin\SystemController::class, 'run']);
        $r->get('/activity', [Admin\SystemController::class, 'activity']);
        $r->get('/backups', [Admin\SystemController::class, 'backups']);
        $r->post('/backups', [Admin\SystemController::class, 'createBackup']);
        $r->get('/backups/download/{name}', [Admin\SystemController::class, 'downloadBackup']);
        $r->post('/backups/restore', [Admin\SystemController::class, 'restoreBackup']);
        $r->post('/backups/delete/{name}', [Admin\SystemController::class, 'deleteBackup']);
    });
};
