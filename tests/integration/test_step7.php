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

function check(bool $ok, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "[PASS] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

/**
 * @return array{status: int, headers: array<string, list<string>>, body: string}
 */
function httpReq(string $method, string $url, ?array $data = null, array &$jar = [], bool $follow = false): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $follow);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

    $headers = [];
    if ($jar !== []) {
        $pairs = [];
        foreach ($jar as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }

    if ($data !== null) {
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
        throw new RuntimeException("cURL error: {$err}");
    }

    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $parsed = [];
    foreach (preg_split('/\r\n|\n/', substr($raw, 0, $hSize)) ?: [] as $line) {
        $pos = strpos($line, ':');
        if ($pos === false) {
            continue;
        }
        $n = strtolower(trim(substr($line, 0, $pos)));
        $v = trim(substr($line, $pos + 1));
        $parsed[$n][] = $v;
        if ($n === 'set-cookie') {
            $kv = explode('=', trim(explode(';', $val = $v)[0]), 2);
            if (count($kv) === 2) {
                if ($kv[1] === '' || stripos($val, 'max-age=0') !== false) {
                    unset($jar[$kv[0]]);
                } else {
                    $jar[$kv[0]] = $kv[1];
                }
            }
        }
    }

    return ['status' => $status, 'headers' => $parsed, 'body' => substr($raw, $hSize)];
}

function getMetaCsrf(string $html): ?string
{
    return preg_match('/meta name="csrf-token" content="([a-f0-9]+)"/', $html, $m) ? $m[1] : null;
}

$pdo = Database::connect(require $projectRoot . '/config/database.php');
$usersBefore = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

// 1. Apply migration 005
echo "=== 1. MIGRATION 005 (AUDIT LOG TABLES) ===\n";
$migSql = (string) file_get_contents($projectRoot . '/database/migrations/005_create_admin_audit_logs.sql');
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
$tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('inventory_adjustments', 'order_status_history')")->fetchAll(PDO::FETCH_COLUMN);
check(count($tables) === 2, 'Audit log tables created (inventory_adjustments, order_status_history)');

$testEmails = ['s7-admin@example.invalid', 's7-cust@example.invalid'];
$cleanup = static function () use ($pdo, $testEmails): void {
    $pdo->prepare("DELETE FROM webhook_events WHERE event_id LIKE 'evt_s7_%'")->execute();
    $ph = implode(',', array_fill(0, count($testEmails), '?'));
    $uStmt = $pdo->prepare("SELECT id FROM users WHERE email IN ({$ph})");
    $uStmt->execute($testEmails);
    $uids = $uStmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($uids as $uid) {
        $pdo->prepare('DELETE FROM inventory_adjustments WHERE admin_user_id = ?')->execute([(int) $uid]);
        $pdo->prepare('DELETE FROM order_status_history WHERE changed_by_user_id = ?')->execute([(int) $uid]);
        $oStmt = $pdo->prepare('SELECT id FROM orders WHERE user_id = ?');
        $oStmt->execute([(int) $uid]);
        foreach ($oStmt->fetchAll(PDO::FETCH_COLUMN) as $oid) {
            $pdo->prepare('DELETE FROM order_status_history WHERE order_id = ?')->execute([(int) $oid]);
            $pdo->prepare('DELETE FROM stock_reservations WHERE order_id = ?')->execute([(int) $oid]);
            $pdo->prepare('DELETE FROM payments WHERE order_id = ?')->execute([(int) $oid]);
            $pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([(int) $oid]);
            $pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([(int) $oid]);
        }
    }
    $pdo->prepare("DELETE FROM login_attempts WHERE email IN ({$ph})")->execute($testEmails);
    $pdo->prepare("DELETE FROM users WHERE email IN ({$ph})")->execute($testEmails);
    $pdo->prepare("DELETE FROM product_variants WHERE sku = 'TC-S7-INV'")->execute();
    $pdo->prepare("DELETE FROM products WHERE slug = 'step7-inv-item'")->execute();
};
$cleanup();

$php = PHP_BINARY;
$prepend = __DIR__ . '/env_prepend.php';
$router = __DIR__ . '/ci_router.php';
$devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$proc = proc_open(
    [$php, '-S', '127.0.0.1:8095', '-t', $projectRoot . '/public', $router],
    [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']],
    $pipes
);

try {
    usleep(700000);
    $base = 'http://127.0.0.1:8095';

    // Seed isolated Step 7 test users & records
    $adminPwd = 'S7Admin!'.bin2hex(random_bytes(4));
    $custPwd = 'S7Cust!'.bin2hex(random_bytes(4));
    $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')->execute(['S7 Admin', 's7-admin@example.invalid', password_hash($adminPwd, PASSWORD_DEFAULT), 'admin']);
    $adminId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')->execute(['S7 <script>alert(1)</script>', 's7-cust@example.invalid', password_hash($custPwd, PASSWORD_DEFAULT), 'customer']);
    $custId = (int) $pdo->lastInsertId();

    $pdo->prepare("INSERT INTO products (name, slug, category, base_price, is_active) VALUES ('S7 Inv Product', 'step7-inv-item', 'Test', '1500.00', 1)")->execute();
    $prodId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO product_variants (product_id, sku, variant_name, attributes, price, stock_quantity, reserved_quantity, is_active) VALUES (?, 'TC-S7-INV', 'Standard', '{}', '1500.00', 10, 2, 1)")->execute([$prodId]);
    $varId = (int) $pdo->lastInsertId();

    // Pending order with active reservation (2 units) and historical snapshot name/price
    $pdo->prepare("INSERT INTO orders (user_id, order_number, subtotal, total_amount, currency, shipping_name, shipping_phone, shipping_address_line, shipping_city, shipping_state, shipping_postal_code, payment_status, order_status) VALUES (?, 'TC-S7-PEND1', '2800.00', '2800.00', 'INR', 'S7 Hiker', '9876543210', '10 Pine Rd', 'BLR', 'KA', '560001', 'pending', 'pending')")->execute([$custId]);
    $pendOrderId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO order_items (order_id, variant_id, product_name, variant_name, sku, unit_price, quantity, line_total) VALUES (?, ?, 'Historical Old Name', 'Old Variant', 'TC-S7-OLD', '1400.00', 2, '2800.00')")->execute([$pendOrderId, $varId]);
    $pdo->prepare("INSERT INTO stock_reservations (order_id, variant_id, quantity, status, reserved_at, expires_at) VALUES (?, ?, 2, 'active', NOW(), DATE_ADD(NOW(), INTERVAL 15 MINUTE))")->execute([$pendOrderId, $varId]);
    $pdo->prepare("INSERT INTO payments (order_id, gateway, gateway_order_id, gateway_payment_id, amount, currency, status, signature_verified) VALUES (?, 'razorpay', 'order_S7_PEND', NULL, '2800.00', 'INR', 'created', 0)")->execute([$pendOrderId]);

    // Confirmed + paid order + captured payment + confirmed reservation
    $pdo->prepare("INSERT INTO orders (user_id, order_number, subtotal, total_amount, currency, payment_status, order_status) VALUES (?, 'TC-S7-PAID1', '1500.00', '1500.00', 'INR', 'paid', 'confirmed')")->execute([$custId]);
    $paidOrderId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO payments (order_id, gateway, gateway_order_id, gateway_payment_id, amount, currency, status, signature_verified) VALUES (?, 'razorpay', 'order_S7_PAID', 'pay_S7_PAID', '1500.00', 'INR', 'captured', 1)")->execute([$paidOrderId]);
    $pdo->prepare("INSERT INTO stock_reservations (order_id, variant_id, quantity, status, reserved_at, expires_at, confirmed_at) VALUES (?, ?, 1, 'confirmed', NOW(), DATE_ADD(NOW(), INTERVAL 15 MINUTE), NOW())")->execute([$paidOrderId, $varId]);

    // Manual resolution order + failed payment + expired reservation
    $pdo->prepare("INSERT INTO orders (user_id, order_number, subtotal, total_amount, currency, payment_status, order_status) VALUES (?, 'TC-S7-MAN1', '1500.00', '1500.00', 'INR', 'paid', 'manual_resolution')")->execute([$custId]);
    $manOrderId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO payments (order_id, gateway, gateway_order_id, gateway_payment_id, amount, currency, status, signature_verified) VALUES (?, 'razorpay', 'order_S7_FAIL', NULL, '1500.00', 'INR', 'failed', 0)")->execute([$manOrderId]);
    $pdo->prepare("INSERT INTO stock_reservations (order_id, variant_id, quantity, status, reserved_at, expires_at, released_at) VALUES (?, ?, 1, 'expired', NOW(), DATE_SUB(NOW(), INTERVAL 10 MINUTE), NOW())")->execute([$manOrderId, $varId]);

    // Webhook events
    $pdo->prepare("INSERT INTO webhook_events (gateway, event_id, event_type, payload, processing_status, received_at, processed_at) VALUES ('razorpay', 'evt_s7_ok', 'payment.captured', '{}', 'processed', NOW(), NOW())")->execute();
    $pdo->prepare("INSERT INTO webhook_events (gateway, event_id, event_type, payload, processing_status, received_at, processed_at, error_message) VALUES ('razorpay', 'evt_s7_fail', 'payment.failed', '{}', 'failed', NOW(), NOW(), 'db_error_1205')")->execute();

    // --- 2. Guest & Customer Authorization ---
    echo "\n=== 2. AUTHORIZATION GUARDS ===\n";
    $gJar = [];
    foreach (['/admin', '/admin/orders', '/admin/inventory', '/admin/reservations', '/admin/payments', '/admin/webhooks'] as $path) {
        $r = httpReq('GET', $base . $path, null, $gJar);
        check($r['status'] === 302 && ($r['headers']['location'][0] ?? '') === '/login', "Guest GET {$path} redirects to /login");
    }

    $cJar = [];
    $cLogin = httpReq('GET', $base . '/login', null, $cJar);
    httpReq('POST', $base . '/login', ['_csrf_token' => getMetaCsrf($cLogin['body']), 'email' => 's7-cust@example.invalid', 'password' => $custPwd], $cJar);
    foreach (['/admin', '/admin/orders', '/admin/inventory', '/admin/reservations', '/admin/payments', '/admin/webhooks'] as $path) {
        $r = httpReq('GET', $base . $path, null, $cJar);
        check($r['status'] === 403, "Customer GET {$path} returns 403");
    }
    check(httpReq('POST', $base . "/admin/orders/{$pendOrderId}/status", ['_csrf_token' => 'x', 'order_status' => 'cancelled'], $cJar)['status'] === 403, 'Customer POST order status returns 403');
    check(httpReq('POST', $base . "/admin/inventory/{$varId}/adjust", ['_csrf_token' => 'x', 'new_stock_quantity' => 50, 'reason' => 'hack'], $cJar)['status'] === 403, 'Customer POST inventory adjust returns 403');

    // --- 3. Admin Login & Dashboard ---
    echo "\n=== 3. ADMIN DASHBOARD ===\n";
    $aJar = [];
    $aLogin = httpReq('GET', $base . '/login', null, $aJar);
    httpReq('POST', $base . '/login', ['_csrf_token' => getMetaCsrf($aLogin['body']), 'email' => 's7-admin@example.invalid', 'password' => $adminPwd], $aJar);
    $dash = httpReq('GET', $base . '/admin', null, $aJar);
    $csrf = getMetaCsrf($dash['body']);
    check($dash['status'] === 200 && str_contains($dash['body'], 'Welcome to TrailCart Admin') && str_contains($dash['body'], 'Manual Resolution') && !str_contains($dash['body'], 'password_hash'), 'Admin dashboard renders metrics without secrets');

    // --- 4. Orders, Filters, Snapshots, XSS, Invalid IDs & Status Transitions ---
    echo "\n=== 4. ORDER MANAGEMENT & CONTROLLED TRANSITIONS ===\n";
    $ordersList = httpReq('GET', $base . '/admin/orders', null, $aJar);
    check($ordersList['status'] === 200 && str_contains($ordersList['body'], 'TC-S7-PEND1') && str_contains($ordersList['body'], 'TC-S7-PAID1'), 'Admin order listing shows orders');
    check(!str_contains($ordersList['body'], '<script>alert(1)</script>') && str_contains($ordersList['body'], '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Customer name HTML-escaped (XSS prevented)');

    $filtered = httpReq('GET', $base . '/admin/orders?order_status=manual_resolution&payment_status=paid&order_number=MAN1', null, $aJar);
    check($filtered['status'] === 200 && str_contains($filtered['body'], 'TC-S7-MAN1') && !str_contains($filtered['body'], 'TC-S7-PEND1'), 'Order status/payment/ref filters work');

    $detail = httpReq('GET', $base . "/admin/orders/{$pendOrderId}", null, $aJar);
    check($detail['status'] === 200 && str_contains($detail['body'], 'Historical Old Name') && str_contains($detail['body'], 'TC-S7-OLD') && str_contains($detail['body'], '1,400.00'), 'Order detail shows historical snapshot name/SKU/price');

    check(httpReq('GET', $base . '/admin/orders/abc', null, $aJar)['status'] === 404, 'Non-numeric order ID returns 404');
    check(httpReq('GET', $base . '/admin/orders/999999', null, $aJar)['status'] === 404, 'Unknown order ID returns 404');

    // CSRF rejected
    check(httpReq('POST', $base . "/admin/orders/{$pendOrderId}/status", ['_csrf_token' => 'bad', 'order_status' => 'cancelled'], $aJar)['status'] === 419, 'Order status update rejects invalid CSRF (419)');

    // Admin CANNOT transition pending -> confirmed or spoof payment_status=paid
    httpReq('POST', $base . "/admin/orders/{$pendOrderId}/status", ['_csrf_token' => $csrf, 'order_status' => 'confirmed', 'payment_status' => 'paid'], $aJar);
    $chkPend = $pdo->query("SELECT order_status, payment_status FROM orders WHERE id = {$pendOrderId}")->fetch(PDO::FETCH_ASSOC);
    check($chkPend['order_status'] === 'pending' && $chkPend['payment_status'] === 'pending', 'Invalid transition pending->confirmed and payment_status spoof blocked');

    // Valid transition pending -> cancelled releases active reservation & logs audit row
    $cancelRes = httpReq('POST', $base . "/admin/orders/{$pendOrderId}/status", ['_csrf_token' => $csrf, 'order_status' => 'cancelled', 'note' => 'Customer requested cancellation'], $aJar);
    check($cancelRes['status'] === 302, 'Valid transition pending->cancelled succeeds');
    $chkAfterCancel = $pdo->query("SELECT order_status, payment_status FROM orders WHERE id = {$pendOrderId}")->fetch(PDO::FETCH_ASSOC);
    $varAfterCancel = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$varId}")->fetch(PDO::FETCH_ASSOC);
    $histCount = (int) $pdo->query("SELECT COUNT(*) FROM order_status_history WHERE order_id = {$pendOrderId} AND old_status = 'pending' AND new_status = 'cancelled'")->fetchColumn();
    check($chkAfterCancel['order_status'] === 'cancelled' && $chkAfterCancel['payment_status'] === 'pending' && (int) $varAfterCancel['reserved_quantity'] === 0 && $histCount === 1, 'Cancel releases reservation, preserves payment_status, records audit log');

    // --- 5. Inventory Monitoring & Audited Adjustment ---
    echo "\n=== 5. INVENTORY MONITORING & ADJUSTMENTS ===\n";
    $invList = httpReq('GET', $base . '/admin/inventory', null, $aJar);
    check($invList['status'] === 200 && str_contains($invList['body'], 'TC-S7-INV'), 'Admin inventory listing displays variants');

    // Re-set reserved to 2 temporarily to test below-reserved guard
    $pdo->prepare("UPDATE product_variants SET stock_quantity = 10, reserved_quantity = 2 WHERE id = {$varId}")->execute();
    $invDetail = httpReq('GET', $base . "/admin/inventory/{$varId}", null, $aJar);
    check($invDetail['status'] === 200 && str_contains($invDetail['body'], 'TC-S7-INV') && str_contains($invDetail['body'], 'TC-S7-PEND1'), 'Inventory detail displays available stock and reservation history');

    check(httpReq('POST', $base . "/admin/inventory/{$varId}/adjust", ['_csrf_token' => 'bad', 'new_stock_quantity' => 15, 'reason' => 'Restock'], $aJar)['status'] === 419, 'Inventory adjustment rejects invalid CSRF (419)');

    // Reject below reserved (1 < 2)
    httpReq('POST', $base . "/admin/inventory/{$varId}/adjust", ['_csrf_token' => $csrf, 'new_stock_quantity' => 1, 'reason' => 'Bad count'], $aJar);
    check((int) $pdo->query("SELECT stock_quantity FROM product_variants WHERE id = {$varId}")->fetchColumn() === 10, 'Physical stock below reserved_quantity rejected');

    // Valid adjustment (10 -> 15) + ignores spoofed reserved_quantity=0
    httpReq('POST', $base . "/admin/inventory/{$varId}/adjust", ['_csrf_token' => $csrf, 'new_stock_quantity' => 15, 'reserved_quantity' => 0, 'reason' => 'Restock batch 7'], $aJar);
    $adjVar = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$varId}")->fetch(PDO::FETCH_ASSOC);
    $adjLog = $pdo->query("SELECT old_quantity, new_quantity, reason FROM inventory_adjustments WHERE variant_id = {$varId} ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    check((int) $adjVar['stock_quantity'] === 15 && (int) $adjVar['reserved_quantity'] === 2, 'Valid adjustment updates physical stock only; reserved_quantity untouched');
    check($adjLog && (int) $adjLog['old_quantity'] === 10 && (int) $adjLog['new_quantity'] === 15 && $adjLog['reason'] === 'Restock batch 7', 'Adjustment audit log recorded accurately');

    // --- 6. Reservations, Payments & Webhooks Monitoring ---
    echo "\n=== 6. RESERVATIONS, PAYMENTS & WEBHOOKS MONITORING ===\n";
    $resExp = httpReq('GET', $base . '/admin/reservations?status=expired', null, $aJar);
    check($resExp['status'] === 200 && str_contains($resExp['body'], 'TC-S7-MAN1') && !str_contains($resExp['body'], 'TC-S7-PAID1'), 'Reservation expired filter works');

    $payCap = httpReq('GET', $base . '/admin/payments?status=captured', null, $aJar);
    check($payCap['status'] === 200 && str_contains($payCap['body'], 'pay_S7_PAID') && !str_contains($payCap['body'], 'order_S7_FAIL'), 'Payment captured filter works');

    $whFail = httpReq('GET', $base . '/admin/webhooks?status=failed&event_type=payment.failed', null, $aJar);
    check($whFail['status'] === 200 && str_contains($whFail['body'], 'evt_s7_fail') && !str_contains($whFail['body'], 'evt_s7_ok'), 'Webhook status & event_type filters work');
    check(!str_contains($whFail['body'], 'RAZORPAY_WEBHOOK_SECRET') && !str_contains($whFail['body'], 'Replay'), 'Webhook view exposes no secrets or unsafe replay controls');
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    $cleanup();
}

echo "\n=== 7. CLEANUP VERIFICATION ===\n";
$usersAfter = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$ordersAfter = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$adjAfter = (int) $pdo->query('SELECT COUNT(*) FROM inventory_adjustments')->fetchColumn();
check($usersAfter === $usersBefore && $ordersAfter === 0 && $adjAfter === 0, 'All synthetic Step 7 data cleaned up', "users={$usersAfter}, orders={$ordersAfter}, adjustments={$adjAfter}");

echo "\nSUMMARY: PASSED={$passed}, FAILED={$failed}\n";
exit($failed === 0 ? 0 : 1);
