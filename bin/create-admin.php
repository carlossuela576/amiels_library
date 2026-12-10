<?php
declare(strict_types=1);

/**
 * Create an additional administrator (e.g. recovery when all admins are locked out).
 *   php bin/create-admin.php --username=jdoe --email=jdoe@example.edu --first=Juan --last=Dela\ Cruz --password=Secret123
 * Omit --password to be prompted.
 */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Validator;
use App\Services\UserService;

$o = getopt('', ['username:', 'email:', 'first:', 'last:', 'password:', 'employee-no:']);
if (!isset($o['password'])) {
    echo 'Password: ';
    $o['password'] = trim((string) fgets(STDIN));
}
$data = [
    'username' => $o['username'] ?? '', 'email' => $o['email'] ?? '', 'first_name' => $o['first'] ?? '', 'last_name' => $o['last'] ?? '',
    'password' => $o['password'], 'employee_no' => $o['employee-no'] ?? ('ADMIN-' . strtoupper(bin2hex(random_bytes(2)))),
];
$v = Validator::make($data, [
    'username' => 'required|alpha_dash|min:3|max:50|unique:users,username', 'email' => 'required|email|unique:users,email',
    'first_name' => 'required|max:80', 'last_name' => 'required|max:80', 'password' => 'required|password',
    'employee_no' => 'required|unique:librarian_profiles,employee_no',
]);
if ($v->fails()) {
    foreach ($v->errors() as $e) {
        fwrite(STDERR, " - $e\n");
    }
    exit(1);
}
$id = UserService::createStaff($data + ['is_admin' => 1, 'position' => 'Administrator', 'middle_name' => null, 'contact_number' => null]);
echo "Administrator #$id ({$data['username']}) created.\n";
