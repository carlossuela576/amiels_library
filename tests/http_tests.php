<?php
declare(strict_types=1);

/**
 * HTTP-level tests against a throw-away PHP built-in server bound to the TEST database.
 * Included from tests/run.php ($T, $db, $base, $testDb are in scope).
 */

use App\Core\Database;

final class Http
{
    private string $jar;

    public function __construct(private string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'lmsjar');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    /** @return array{status:int, body:string, location:string, headers:string} */
    public function req(string $method, string $path, array $data = [], array $headers = []): array
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 20,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $head = substr($raw, 0, $hs);
        preg_match('/^Location:\s*(.+)$/mi', $head, $m);
        return ['status' => $status, 'body' => substr($raw, $hs), 'location' => trim($m[1] ?? ''), 'headers' => $head];
    }

    public function get(string $path): array
    {
        return $this->req('GET', $path);
    }

    public function token(string $page = '/login'): string
    {
        $r = $this->get($page);
        preg_match('/name="_csrf" value="([^"]+)"/', $r['body'], $m);
        return $m[1] ?? '';
    }

    /** POST with a fresh CSRF token taken from $page. */
    public function post(string $path, array $data, string $page): array
    {
        return $this->req('POST', $path, $data + ['_csrf' => $this->token($page)]);
    }

    public function login(string $user, string $pass): array
    {
        return $this->post('/login', ['login' => $user, 'password' => $pass], '/login');
    }

    /** Flash messages of the next page (follows a redirect). */
    public function flash(array $res): string
    {
        $next = $res['location'] ? $this->get(parse_url($res['location'], PHP_URL_PATH) . (parse_url($res['location'], PHP_URL_QUERY) ? '?' . parse_url($res['location'], PHP_URL_QUERY) : '')) : $res;
        preg_match('/class="flash-data">([^<]*)</', $next['body'], $m);
        return html_entity_decode($m[1] ?? '', ENT_QUOTES);
    }

    public function sessionId(): string
    {
        foreach (file($this->jar) ?: [] as $line) {
            $parts = explode("\t", trim($line));
            if (count($parts) === 7 && $parts[5] === 'amiels_lms') {
                return $parts[6];
            }
        }
        return '';
    }
}

$T->section('HTTP: authentication, access control and web security');

$port = 8099;
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', 'public', 'public/router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $base . '/storage/logs/test-server.log', 'a'], 2 => ['file', $base . '/storage/logs/test-server.log', 'a']],
    $srvPipes, $base, ['DB_DATABASE' => $testDb, 'MAIL_DRIVER' => 'log'] + getenv(), ['bypass_shell' => true]);
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) {
    usleep(100000);
    $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
    if ($fp) {
        fclose($fp);
        $up = true;
    }
}
if (!$up) {
    $T->test('Start test web server', fn () => ok(false, "could not start php -S on port $port"));
    return;
}
$url = "http://127.0.0.1:$port";
$db = Database::get();

$T->test('1/3 (HTTP). Student registers through the form, then signs in', function () use ($url, $db) {
    $c = new Http($url);
    $r = $c->post('/register', ['student_no' => '2026-7001', 'first_name' => 'Web', 'middle_name' => '', 'last_name' => 'Student', 'email' => 'web.student@test.local',
        'contact_number' => '09171234567', 'department_id' => '', 'course' => 'BSIT', 'year_level' => '1', 'username' => 'webstudent',
        'password' => 'W3b!Student', 'password_confirmation' => 'W3b!Student', 'agree' => '1', 'role' => 'staff', 'is_admin' => '1'], '/register');
    eq(302, $r['status'], 'redirect after registration');
    $u = $db->fetch("SELECT * FROM users WHERE username = 'webstudent'");
    ok($u !== null, 'account created');
    ok($u['role'] === 'student' && (int) $u['is_admin'] === 0, 'role/is_admin fields in the request are ignored (no privilege escalation)');
    $c2 = new Http($url);
    $before = $c2->sessionId();
    $c2->get('/login');
    $pre = $c2->sessionId();
    $r = $c2->login('webstudent', 'W3b!Student');
    eq(302, $r['status']);
    ok(str_ends_with($r['location'], '/student'), 'redirected to student dashboard: ' . $r['location']);
    ok($c2->sessionId() !== '' && $c2->sessionId() !== $pre, 'session id regenerated on login (fixation defence)');
    eq(200, $c2->get('/student')['status']);
});

$T->test('2 (HTTP). Duplicate registration is rejected with a clear message', function () use ($url, $db) {
    $c = new Http($url);
    $n = (int) $db->fetchColumn('SELECT COUNT(*) FROM users');
    $r = $c->post('/register', ['student_no' => '2026-7001', 'first_name' => 'Dup', 'last_name' => 'User', 'email' => 'WEB.student@test.local',
        'username' => 'webstudent', 'password' => 'W3b!Student', 'password_confirmation' => 'W3b!Student', 'agree' => '1'], '/register');
    eq(302, $r['status']);
    ok(str_contains($r['location'], '/register'), 'sent back to the form');
    $page = $c->get('/register')['body'];
    ok(str_contains($page, 'already') || str_contains($page, 'taken'), 'field error shown');
    eq($n, (int) $db->fetchColumn('SELECT COUNT(*) FROM users'), 'no account created');
});

$T->test('4. A student cannot access administrative pages', function () use ($url) {
    $c = new Http($url);
    $c->login('webstudent', 'W3b!Student');
    foreach (['/admin', '/admin/students', '/admin/students/1', '/admin/reports/students', '/admin/backups', '/admin/settings', '/admin/audit', '/admin/api/patron?q=a'] as $p) {
        eq(403, $c->get($p)['status'], "GET $p");
    }
    $r = $c->post('/admin/fines/charge', ['student' => 'webstudent', 'fine_type' => 'other', 'amount' => '1', 'description' => 'x'], '/student');
    eq(403, $r['status'], 'POST to admin action refused');
});

$T->test('Guests are redirected to sign in; librarians cannot reach administrator-only pages', function () use ($url) {
    $g = new Http($url);
    foreach (['/student', '/student/loans', '/admin', '/notifications'] as $p) {
        $r = $g->get($p);
        ok($r['status'] === 302 && str_contains($r['location'], '/login'), "guest $p → login");
    }
    $l = new Http($url);
    $l->login('libby', 'L1brarian!Pass');
    eq(200, $l->get('/admin')['status'], 'librarian reaches the staff dashboard');
    eq(200, $l->get('/admin/circulation')['status']);
    foreach (['/admin/librarians', '/admin/settings', '/admin/rules', '/admin/backups', '/admin/system'] as $p) {
        eq(403, $l->get($p)['status'], "librarian GET $p");
    }
    $a = new Http($url);
    $a->login('testadmin', 'Adm1n!Pass#2026');
    foreach (['/admin', '/admin/librarians', '/admin/settings', '/admin/backups', '/admin/system', '/admin/reports/loans'] as $p) {
        eq(200, $a->get($p)['status'], "admin GET $p");
    }
});

$T->test('CSRF: state-changing requests without a valid token are refused', function () use ($url, $db) {
    $c = new Http($url);
    $c->login('webstudent', 'W3b!Student');
    $book = (int) $db->fetchColumn("SELECT id FROM books WHERE status = 'active' ORDER BY id LIMIT 1");
    $n = (int) $db->fetchColumn('SELECT COUNT(*) FROM borrowing_requests');
    eq(419, $c->req('POST', '/student/requests', ['book_id' => $book])['status'], 'missing token');
    eq(419, $c->req('POST', '/student/requests', ['book_id' => $book, '_csrf' => str_repeat('a', 64)])['status'], 'forged token');
    eq($n, (int) $db->fetchColumn('SELECT COUNT(*) FROM borrowing_requests'), 'nothing created');
    $r = $c->post('/student/requests', ['book_id' => $book], '/student');
    eq(302, $r['status'], 'valid token accepted');
});

$T->test('26 (HTTP). Students cannot read or change other students\' records (IDOR)', function () use ($url, $db) {
    $c = new Http($url);
    $c->login('webstudent', 'W3b!Student');
    $me = (int) $db->fetchColumn("SELECT id FROM users WHERE username = 'webstudent'");
    $pay = (int) $db->fetchColumn('SELECT id FROM payments WHERE user_id <> :u LIMIT 1', ['u' => $me]);
    eq(404, $c->get("/student/payments/$pay/receipt")['status'], 'another student\'s receipt');
    $req = (int) $db->fetchColumn("SELECT id FROM borrowing_requests WHERE user_id <> :u AND status = 'pending' LIMIT 1", ['u' => $me]);
    if ($req) {
        $c->post("/student/requests/$req/cancel", [], '/student');
        eq('pending', $db->fetchColumn('SELECT status FROM borrowing_requests WHERE id = :id', ['id' => $req]), 'another student\'s request untouched');
    }
    $loan = (int) $db->fetchColumn("SELECT id FROM loans WHERE user_id <> :u AND returned_at IS NULL LIMIT 1", ['u' => $me]);
    if ($loan) {
        $due = $db->fetchColumn('SELECT due_at FROM loans WHERE id = :id', ['id' => $loan]);
        $c->post("/student/loans/$loan/renew", [], '/student');
        eq($due, $db->fetchColumn('SELECT due_at FROM loans WHERE id = :id', ['id' => $loan]), 'another student\'s loan not renewed');
    }
    $fine = (int) $db->fetchColumn("SELECT id FROM fines WHERE user_id <> :u LIMIT 1", ['u' => $me]);
    $c->post("/student/fines/$fine/dispute", ['reason' => 'This is not my fine at all, please check.'], '/student');
    eq(0, (int) $db->fetchColumn('SELECT COUNT(*) FROM fine_disputes WHERE fine_id = :f AND user_id = :u', ['f' => $fine, 'u' => $me]), 'cannot dispute another student\'s fine');
});

$T->test('Login throttling locks out repeated failures', function () use ($url) {
    $c = new Http($url);
    for ($i = 0; $i < 5; $i++) {
        $c->login('libby', 'wrong-password-' . $i);
    }
    $r = $c->login('libby', 'L1brarian!Pass');
    ok(str_contains($r['location'], '/login'), 'correct password refused while locked');
    ok(stripos($c->flash($r), 'too many') !== false, 'lockout message shown');
});

$T->test('Output is escaped (XSS) and security headers are sent', function () use ($url) {
    $c = new Http($url);
    $c->login('webstudent', 'W3b!Student');
    $c->post('/student/profile', ['middle_name' => '<script>alert(1)</script>', 'contact_number' => '', 'course' => '', 'year_level' => '', 'department_id' => ''], '/student/profile');
    $page = $c->get('/student/profile');
    ok(!str_contains($page['body'], '<script>alert(1)</script>'), 'raw script tag not echoed');
    ok(str_contains($page['body'], '&lt;script&gt;alert(1)&lt;/script&gt;'), 'shown as text');
    ok(stripos($page['headers'], "Content-Security-Policy: default-src 'self'") !== false, 'CSP header');
    ok(stripos($page['headers'], 'X-Frame-Options: SAMEORIGIN') !== false, 'clickjacking header');
    ok(stripos($page['headers'], 'X-Content-Type-Options: nosniff') !== false, 'nosniff header');
    $search = (new Http($url))->get('/catalog?q=' . urlencode('"><img src=x onerror=alert(1)>'));
    ok(!str_contains($search['body'], '<img src=x onerror'), 'search term escaped');
});

$T->test('Private files are not served over the web', function () use ($url) {
    $g = new Http($url);
    foreach (['/.env', '/../.env', '/storage/logs/app.log', '/../storage/backups/', '/config/app.php', '/index.php/../../.env'] as $p) {
        $r = $g->get($p);
        ok($r['status'] === 404 || !str_contains($r['body'], 'APP_KEY'), "$p not exposed (status {$r['status']})");
    }
    ok(!str_contains($g->get('/')['body'], 'DB_PASSWORD'), 'no configuration leaked');
    eq(404, $g->get('/no-such-page')['status'], 'friendly 404');
});

$T->test('Public pages and catalogue work for guests', function () use ($url) {
    $g = new Http($url);
    foreach (['/', '/catalog', '/catalog?q=python', '/faq', '/news', '/page/about', '/page/policies', '/login', '/register', '/forgot-password'] as $p) {
        eq(200, $g->get($p)['status'], "GET $p");
    }
    $json = json_decode($g->get('/api/suggest?q=Py')['body'], true);
    ok(is_array($json), 'autocomplete JSON');
});

$T->test('22 (HTTP). Report exports download real data', function () use ($url) {
    $a = new Http($url);
    $a->login('testadmin', 'Adm1n!Pass#2026');
    $csv = $a->get('/admin/reports/loans?format=csv');
    eq(200, $csv['status']);
    ok(stripos($csv['headers'], 'text/csv') !== false && substr_count($csv['body'], "\n") > 2, 'CSV with rows');
    $pdf = $a->get('/admin/reports/payments?format=pdf');
    ok(str_starts_with($pdf['body'], '%PDF'), 'PDF generated');
    $xls = $a->get('/admin/reports/fines?format=xls');
    ok(str_contains($xls['body'], '<table'), 'Excel export');
});

// Stop the server we started.
proc_terminate($srv);
proc_close($srv);
