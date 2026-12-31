<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';
require __DIR__ . '/hydrate_env.php';

if (is_file($projectRoot . '/.env')) {
    Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();
}

use TrailCart\Core\Database;

$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

/**
 * Minimal HTTP client using PHP streams/cURL with cookie jar tracking.
 * @return array{status: int, headers: array<string, list<string>>, body: string, cookies: array<string, string>}
 */
function httpRequest(
    string $method,
    string $url,
    array $data = [],
    array &$cookieJar = [],
    array $extraHeaders = []
): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

    $headers = $extraHeaders;
    if ($cookieJar !== []) {
        $pairs = [];
        foreach ($cookieJar as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }

    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }

    if ($headers !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException("HTTP error: {$err}");
    }

    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $rawHeaders = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);

    $parsedHeaders = [];
    foreach (preg_split('/\r\n|\n/', $rawHeaders) ?: [] as $line) {
        $pos = strpos($line, ':');
        if ($pos === false) {
            continue;
        }
        $name = strtolower(trim(substr($line, 0, $pos)));
        $value = trim(substr($line, $pos + 1));
        $parsedHeaders[$name][] = $value;

        if ($name === 'set-cookie') {
            $parts = explode(';', $value);
            $kv = explode('=', trim($parts[0]), 2);
            if (count($kv) === 2) {
                $cookieName = $kv[0];
                $cookieVal = $kv[1];
                if ($cookieVal === '' || str_contains(strtolower($value), 'max-age=0') || str_contains(strtolower($value), 'expires=thu, 01 jan 1970') || preg_match('/expires=.*?(197\d|202[0-5])/i', $value)) {
                    unset($cookieJar[$cookieName]);
                } else {
                    $cookieJar[$cookieName] = $cookieVal;
                }
            }
        }
    }

    return [
        'status' => $status,
        'headers' => $parsedHeaders,
        'body' => $body,
        'cookies' => $cookieJar,
    ];
}

function extractCsrf(string $html): ?string
{
    if (preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/', $html, $m)) {
        return $m[1];
    }
    return null;
}

function runProcess(array $cmd, string $stdin = ''): array
{
    $spec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $spec, $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException('Failed to spawn process.');
    }
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    return ['exit' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
}

// --- Setup DB & Run Migration 002 ---
$dbConfig = require $projectRoot . '/config/database.php';
$pdo = Database::connect($dbConfig);

echo "=== 1. MIGRATION 002 (login_attempts) ===\n";
$migSql = (string) file_get_contents($projectRoot . '/database/migrations/002_create_auth_rate_limits.sql');
$migSql = (string) preg_replace('/USE\s+`?trailcart`?\s*;/is', '', $migSql);
$lines = array_filter(preg_split('/\r\n|\r|\n/', $migSql) ?: [], static function (string $l): bool {
    $t = ltrim($l);
    return $t !== '' && !str_starts_with($t, '--');
});
foreach (explode(';', implode("\n", $lines)) as $stmt) {
    $s = trim($stmt);
    if ($s !== '') {
        $pdo->exec($s);
    }
}
$tbl = $pdo->query("SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'login_attempts'")->fetch();
check(is_array($tbl) && $tbl['ENGINE'] === 'InnoDB' && $tbl['TABLE_COLLATION'] === 'utf8mb4_unicode_ci', 'login_attempts table created (InnoDB, utf8mb4_unicode_ci)');

$explain = $pdo->query("EXPLAIN SELECT COUNT(*) FROM login_attempts WHERE email = 'test@example.invalid' AND ip_address = '127.0.0.1' AND successful = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)")->fetch();
check(($explain['key'] ?? '') === 'idx_login_attempts_email_ip_success_time', 'Rate-limit EXPLAIN uses idx_login_attempts_email_ip_success_time', "type={$explain['type']}, key=" . ($explain['key'] ?? 'NULL'));

// Cleanup helper
$testEmails = [
    'step2-customer@example.invalid',
    'step2-inactive@example.invalid',
    'step2-ratelimit@example.invalid',
    'step2-admin@example.invalid',
];
$cleanup = static function () use ($pdo, $testEmails): void {
    $ph = implode(',', array_fill(0, count($testEmails), '?'));
    $pdo->prepare("DELETE FROM login_attempts WHERE email IN ({$ph})")->execute($testEmails);
    $pdo->prepare("DELETE FROM users WHERE email IN ({$ph})")->execute($testEmails);
};
$cleanup();

$php = PHP_BINARY;
$prepend = __DIR__ . '/env_prepend.php';

// --- 2. Start app test server & script-guard test server ---
$router = __DIR__ . '/ci_router.php';
$devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$appProc = proc_open(
    [$php, '-S', '127.0.0.1:8092', '-t', $projectRoot . '/public', $router],
    [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']],
    $appPipes
);
$scriptProc = proc_open(
    [$php, '-S', '127.0.0.1:8093', $projectRoot . '/scripts/create_admin.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']],
    $scriptPipes
);

try {
    usleep(700000);
    $base = 'http://127.0.0.1:8092';

    echo "\n=== 2. SECURITY HEADERS & COOKIE FLAGS ===\n";
    $jar = [];
    $home = httpRequest('GET', $base . '/', [], $jar);
    check($home['status'] === 200 && str_contains($home['body'], 'Welcome to TrailCart'), 'GET / returns 200 with Welcome to TrailCart');
    check(($home['headers']['x-frame-options'][0] ?? '') === 'DENY', 'Header X-Frame-Options: DENY present');
    check(($home['headers']['x-content-type-options'][0] ?? '') === 'nosniff', 'Header X-Content-Type-Options: nosniff present');
    check(isset($home['headers']['content-security-policy'][0]), 'Header Content-Security-Policy present');
    check(isset($home['headers']['referrer-policy'][0]), 'Header Referrer-Policy present');
    check(!isset($home['headers']['x-powered-by']), 'Header X-Powered-By removed');
    $setCookie = $home['headers']['set-cookie'][0] ?? '';
    check(str_contains($setCookie, 'trailcart_session='), 'Session cookie named trailcart_session');
    check(stripos($setCookie, 'HttpOnly') !== false, 'Session cookie sets HttpOnly');
    check(stripos($setCookie, 'SameSite=Lax') !== false, 'Session cookie sets SameSite=Lax');

    echo "\n=== 3. DIRECT ACCESS GUARDS ===\n";
    $directView = httpRequest('GET', $base . '/views/admin/dashboard.php', [], $jar);
    check(
        $directView['status'] === 404 && !str_contains($directView['body'], 'Welcome to TrailCart Admin'),
        'Router blocks direct HTTP access to /views/admin/dashboard.php (404)',
        "status={$directView['status']}"
    );
    $directViewGuard = runProcess([$php, '-d', 'error_reporting=0', $projectRoot . '/public/views/admin/dashboard.php']);
    check(
        $directViewGuard['exit'] === 0 && trim($directViewGuard['stdout']) === '',
        'View file guard exits safely without TRAILCART_VIEW constant'
    );
    $dummyJar = [];
    $scriptHttp = httpRequest('GET', 'http://127.0.0.1:8093/', [], $dummyJar);
    check($scriptHttp['status'] === 403 && str_contains($scriptHttp['body'], 'command line'), 'HTTP access to scripts/create_admin.php returns 403', "status={$scriptHttp['status']}");

    echo "\n=== 4. REGISTRATION TESTS ===\n";
    $regJar = [];
    $regPage = httpRequest('GET', $base . '/register', [], $regJar);
    $regCsrf = extractCsrf($regPage['body']);
    check($regPage['status'] === 200 && $regCsrf !== null, 'GET /register renders form with CSRF token');

    $badCsrfReg = httpRequest('POST', $base . '/register', [
        '_csrf_token' => 'invalid-token',
        'name' => 'Bad Csrf',
        'email' => 'step2-customer@example.invalid',
        'password' => 'TrailPass!123',
        'password_confirmation' => 'TrailPass!123',
    ], $regJar);
    check($badCsrfReg['status'] === 419, 'POST /register with invalid CSRF rejected (419)', "status={$badCsrfReg['status']}");

    $badEmailReg = httpRequest('POST', $base . '/register', [
        '_csrf_token' => $regCsrf,
        'name' => 'Aarav Mehta',
        'email' => 'not-an-email',
        'password' => 'TrailPass!123',
        'password_confirmation' => 'TrailPass!123',
    ], $regJar);
    check($badEmailReg['status'] === 422 && str_contains($badEmailReg['body'], 'valid email'), 'Invalid email rejected (422)');

    $mismatchReg = httpRequest('POST', $base . '/register', [
        '_csrf_token' => $regCsrf,
        'name' => 'Aarav Mehta',
        'email' => 'step2-customer@example.invalid',
        'password' => 'TrailPass!123',
        'password_confirmation' => 'Different!123',
    ], $regJar);
    check($mismatchReg['status'] === 422 && str_contains($mismatchReg['body'], 'do not match'), 'Mismatched password confirmation rejected (422)');

    $shortPwdReg = httpRequest('POST', $base . '/register', [
        '_csrf_token' => $regCsrf,
        'name' => 'Aarav Mehta',
        'email' => 'step2-customer@example.invalid',
        'password' => 'short',
        'password_confirmation' => 'short',
    ], $regJar);
    check($shortPwdReg['status'] === 422 && str_contains($shortPwdReg['body'], '8 characters'), 'Short password rejected (422)');

    // Valid registration WITH attempted role escalation parameter
    $custPassword = 'CustPass!'.bin2hex(random_bytes(4));
    $validReg = httpRequest('POST', $base . '/register', [
        '_csrf_token' => $regCsrf,
        'name' => 'Aarav Mehta',
        'email' => 'step2-customer@example.invalid',
        'password' => $custPassword,
        'password_confirmation' => $custPassword,
        'role' => 'admin',
    ], $regJar);
    check($validReg['status'] === 302 && ($validReg['headers']['location'][0] ?? '') === '/login', 'Valid registration redirects to /login (302)');

    $dbCust = $pdo->prepare('SELECT id, role, password, is_active FROM users WHERE email = ?');
    $dbCust->execute(['step2-customer@example.invalid']);
    $custRow = $dbCust->fetch();
    check(is_array($custRow) && $custRow['role'] === 'customer', 'Registered user assigned role=customer despite POST role=admin');
    check(is_array($custRow) && $custRow['password'] !== $custPassword && password_verify($custPassword, $custRow['password']), 'Password securely hashed and verifies with password_verify()');

    $dupReg = httpRequest('POST', $base . '/register', [
        '_csrf_token' => $regCsrf,
        'name' => 'Duplicate User',
        'email' => 'step2-customer@example.invalid',
        'password' => $custPassword,
        'password_confirmation' => $custPassword,
    ], $regJar);
    check($dupReg['status'] === 422 && str_contains($dupReg['body'], 'already exists'), 'Duplicate email registration rejected (422)');

    echo "\n=== 5. ADMIN CLI SCRIPT TESTS ===\n";
    $adminPassword = 'AdminPass!'.bin2hex(random_bytes(4));
    $cliOk = runProcess(
        [$php, '-d', "auto_prepend_file={$prepend}", $projectRoot . '/scripts/create_admin.php'],
        "TrailCart Admin\nstep2-admin@example.invalid\n{$adminPassword}\n{$adminPassword}\n"
    );
    check($cliOk['exit'] === 0 && str_contains($cliOk['stdout'], 'role=admin'), 'CLI create_admin.php creates admin account');

    $dbAdmin = $pdo->prepare('SELECT role, password FROM users WHERE email = ?');
    $dbAdmin->execute(['step2-admin@example.invalid']);
    $adminRow = $dbAdmin->fetch();
    check(is_array($adminRow) && $adminRow['role'] === 'admin' && password_verify($adminPassword, $adminRow['password']), 'CLI admin stored with role=admin and hashed password');

    $cliDup = runProcess(
        [$php, '-d', "auto_prepend_file={$prepend}", $projectRoot . '/scripts/create_admin.php'],
        "TrailCart Admin\nstep2-admin@example.invalid\n{$adminPassword}\n{$adminPassword}\n"
    );
    check($cliDup['exit'] !== 0 && str_contains($cliDup['stderr'], 'already exists'), 'CLI create_admin.php rejects duplicate email');

    echo "\n=== 6. LOGIN, SESSION REGENERATION, RBAC & LOGOUT TESTS ===\n";
    // Guest accessing /admin -> 302 /login
    $guestJar = [];
    $guestAdmin = httpRequest('GET', $base . '/admin', [], $guestJar);
    check($guestAdmin['status'] === 302 && ($guestAdmin['headers']['location'][0] ?? '') === '/login', 'Guest GET /admin redirects to /login (302)');

    // Customer login flow
    $custJar = [];
    $loginPage = httpRequest('GET', $base . '/login', [], $custJar);
    $preLoginSid = $custJar['trailcart_session'] ?? '';
    $loginCsrf = extractCsrf($loginPage['body']);
    check($loginPage['status'] === 200 && $loginCsrf !== null, 'GET /login renders form with CSRF token');

    $badCsrfLogin = httpRequest('POST', $base . '/login', [
        '_csrf_token' => 'wrong',
        'email' => 'step2-customer@example.invalid',
        'password' => $custPassword,
    ], $custJar);
    check($badCsrfLogin['status'] === 419, 'POST /login with invalid CSRF rejected (419)');

    $wrongPwdLogin = httpRequest('POST', $base . '/login', [
        '_csrf_token' => $loginCsrf,
        'email' => 'step2-customer@example.invalid',
        'password' => 'WrongPassword123',
    ], $custJar);
    check($wrongPwdLogin['status'] === 401 && str_contains($wrongPwdLogin['body'], 'Invalid email or password.'), 'Wrong password returns 401 with generic message');

    $unknownEmailLogin = httpRequest('POST', $base . '/login', [
        '_csrf_token' => $loginCsrf,
        'email' => 'nobody@example.invalid',
        'password' => 'WrongPassword123',
    ], $custJar);
    check($unknownEmailLogin['status'] === 401 && str_contains($unknownEmailLogin['body'], 'Invalid email or password.'), 'Unknown email returns identical generic message');

    $custLogin = httpRequest('POST', $base . '/login', [
        '_csrf_token' => $loginCsrf,
        'email' => 'step2-customer@example.invalid',
        'password' => $custPassword,
    ], $custJar);
    $postLoginSid = $custJar['trailcart_session'] ?? '';
    check($custLogin['status'] === 302 && ($custLogin['headers']['location'][0] ?? '') === '/', 'Customer valid login redirects to / (302)');
    check($preLoginSid !== '' && $postLoginSid !== '' && $preLoginSid !== $postLoginSid, 'Session ID regenerated after login');

    // Customer accessing /admin -> 403
    $custAdmin = httpRequest('GET', $base . '/admin', [], $custJar);
    check($custAdmin['status'] === 403, 'Customer GET /admin returns 403 Forbidden', "status={$custAdmin['status']}");

    // GET /logout must NOT log out user
    $getLogout = httpRequest('GET', $base . '/logout', [], $custJar);
    check($getLogout['status'] === 404, 'GET /logout rejected (404)');
    $stillLoggedIn = httpRequest('GET', $base . '/', [], $custJar);
    check(str_contains($stillLoggedIn['body'], 'Aarav Mehta'), 'Customer remains signed in after GET /logout');

    // POST /logout with invalid CSRF must NOT log out user
    $badCsrfLogout = httpRequest('POST', $base . '/logout', ['_csrf_token' => 'bad'], $custJar);
    check($badCsrfLogout['status'] === 419, 'POST /logout with invalid CSRF rejected (419)');

    // Valid POST /logout
    $logoutCsrf = extractCsrf($stillLoggedIn['body']);
    $okLogout = httpRequest('POST', $base . '/logout', ['_csrf_token' => $logoutCsrf], $custJar);
    check($okLogout['status'] === 302 && ($okLogout['headers']['location'][0] ?? '') === '/', 'Valid POST /logout redirects to / (302)');
    $afterLogoutHome = httpRequest('GET', $base . '/', [], $custJar);
    check(!str_contains($afterLogoutHome['body'], 'Aarav Mehta') && str_contains($afterLogoutHome['body'], 'Sign In'), 'Customer session destroyed after POST /logout');

    // Admin login & /admin 200
    $adminJar = [];
    $aLoginPage = httpRequest('GET', $base . '/login', [], $adminJar);
    $aCsrf = extractCsrf($aLoginPage['body']);
    $aLogin = httpRequest('POST', $base . '/login', [
        '_csrf_token' => $aCsrf,
        'email' => 'step2-admin@example.invalid',
        'password' => $adminPassword,
    ], $adminJar);
    check($aLogin['status'] === 302 && ($aLogin['headers']['location'][0] ?? '') === '/admin', 'Admin valid login redirects to /admin (302)');
    $adminDash = httpRequest('GET', $base . '/admin', [], $adminJar);
    check($adminDash['status'] === 200 && str_contains($adminDash['body'], 'Welcome to TrailCart Admin'), 'Admin GET /admin returns 200 with Welcome to TrailCart Admin');

    // Inactive user login blocked with generic error
    $inactivePwd = 'Inactive!'.bin2hex(random_bytes(4));
    $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 0)')
        ->execute(['Inactive Hiker', 'step2-inactive@example.invalid', password_hash($inactivePwd, PASSWORD_DEFAULT), 'customer']);
    $inJar = [];
    $inLoginPage = httpRequest('GET', $base . '/login', [], $inJar);
    $inCsrf = extractCsrf($inLoginPage['body']);
    $inLogin = httpRequest('POST', $base . '/login', [
        '_csrf_token' => $inCsrf,
        'email' => 'step2-inactive@example.invalid',
        'password' => $inactivePwd,
    ], $inJar);
    check($inLogin['status'] === 401 && str_contains($inLogin['body'], 'Invalid email or password.'), 'Inactive user login blocked with generic error (401)');

    echo "\n=== 7. LOGIN RATE LIMITING TESTS ===\n";
    $rlPwd = 'RatePass!'.bin2hex(random_bytes(4));
    $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')
        ->execute(['Rate User', 'step2-ratelimit@example.invalid', password_hash($rlPwd, PASSWORD_DEFAULT), 'customer']);

    $rlJar = [];
    $rlPage = httpRequest('GET', $base . '/login', [], $rlJar);
    $rlCsrf = extractCsrf($rlPage['body']);

    $all401 = true;
    for ($i = 1; $i <= 5; $i++) {
        $resp = httpRequest('POST', $base . '/login', [
            '_csrf_token' => $rlCsrf,
            'email' => 'step2-ratelimit@example.invalid',
            'password' => 'WrongAttempt' . $i,
        ], $rlJar);
        if ($resp['status'] !== 401) {
            $all401 = false;
        }
    }
    check($all401, 'First 5 failed login attempts return 401');

    // 6th attempt with CORRECT password must be blocked (429)
    $blocked = httpRequest('POST', $base . '/login', [
        '_csrf_token' => $rlCsrf,
        'email' => 'step2-ratelimit@example.invalid',
        'password' => $rlPwd,
    ], $rlJar);
    check($blocked['status'] === 429 && str_contains($blocked['body'], 'Too many failed login attempts'), '6th login attempt blocked by rate limit (429)', "status={$blocked['status']}");

    // Verify customer's earlier 1 failure was reset upon customer's successful login
    $custFails = (int) $pdo->query("SELECT COUNT(*) FROM login_attempts WHERE email = 'step2-customer@example.invalid' AND successful = 0")->fetchColumn();
    $custSuccess = (int) $pdo->query("SELECT COUNT(*) FROM login_attempts WHERE email = 'step2-customer@example.invalid' AND successful = 1")->fetchColumn();
    check($custFails === 0 && $custSuccess === 1, 'Successful login resets prior failed attempts and logs success', "fails={$custFails}, success={$custSuccess}");
} finally {
    if (is_resource($appProc)) {
        proc_terminate($appProc);
        proc_close($appProc);
    }
    if (is_resource($scriptProc)) {
        proc_terminate($scriptProc);
        proc_close($scriptProc);
    }
    $cleanup();
    $pdo->prepare("DELETE FROM login_attempts WHERE email = 'nobody@example.invalid'")->execute();
}

echo "\n=== 8. CLEANUP VERIFICATION ===\n";
$uLeft = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$laLeft = (int) $pdo->query('SELECT COUNT(*) FROM login_attempts')->fetchColumn();
check($uLeft === 0 && $laLeft === 0, 'All synthetic test users and login_attempts cleaned up', "users={$uLeft}, login_attempts={$laLeft}");

echo "\nSUMMARY: PASSED={$passed}, FAILED={$failed}\n";
exit($failed === 0 ? 0 : 1);
