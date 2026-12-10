<?php
declare(strict_types=1);

/** Helper process for the concurrency test: waits until a shared start time, then tries to check out the same copy. */
[$_, $student, $barcode, $go, $now] = $argv + [null, '', '', '0', ''];
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Services\CirculationService;

Clock::freeze(new DateTimeImmutable($now));
$db = Database::get();
Auth::actAs($db->fetch("SELECT * FROM users WHERE role = 'staff' AND is_admin = 1 ORDER BY id LIMIT 1"));
while (microtime(true) < (float) $go) {
    usleep(500);
}
try {
    $id = CirculationService::directCheckout($student, $barcode);
    echo "OK loan #$id for $student";
} catch (Throwable $e) {
    echo "REFUSED $student: " . $e->getMessage();
}
