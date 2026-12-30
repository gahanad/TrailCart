<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';
require __DIR__ . '/hydrate_env.php';

if (is_file($projectRoot . '/.env')) {
    Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();
}

use TrailCart\Core\Database;
use TrailCart\Core\Session;
use TrailCart\Repositories\CartRepository;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Repositories\PaymentRepository;
use TrailCart\Repositories\StockReservationRepository;
use TrailCart\Services\CartService;
use TrailCart\Services\InventoryReservationService;
use TrailCart\Services\OrderService;
use TrailCart\Services\PaymentGatewayInterface;
use TrailCart\Services\PaymentService;

class MockStep6Gateway implements PaymentGatewayInterface
{
    public int $seq = 0;
    public array $payments = [];
    public function __construct(private string $secret = 's6_secret', private string $whSecret = 's6_wh') {}
    public function isConfigured(): bool { return true; }
    public function getPublicKeyId(): string { return 'rzp_test_S6MOCK'; }
    public function createOrder(int $amountPaise, string $currency, string $receipt, array $notes = []): array {
        $this->seq++;
        return ['ok' => true, 'id' => 'order_S6_' . $this->seq . '_' . bin2hex(random_bytes(2)), 'amount' => $amountPaise, 'currency' => $currency, 'status' => 'created'];
    }
    public function fetchPayment(string $paymentId): array {
        return isset($this->payments[$paymentId]) ? ['ok' => true] + $this->payments[$paymentId] : ['ok' => false, 'error' => 'Not found'];
    }
    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool {
        return hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $this->secret), $signature);
    }
    public function verifyWebhookSignature(string $rawBody, string $signature): bool {
        return hash_equals(hash_hmac('sha256', $rawBody, $this->whSecret), $signature);
    }
    public function signPay(string $orderId, string $paymentId): string {
        return hash_hmac('sha256', $orderId . '|' . $paymentId, $this->secret);
    }
    public function signWh(string $rawBody): string {
        return hash_hmac('sha256', $rawBody, $this->whSecret);
    }
}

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

function runConcurrent(array $commands): array
{
    $procs = [];
    $pipesList = [];
    foreach ($commands as $i => $cmd) {
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $procs[$i] = proc_open($cmd, $spec, $pipesList[$i]);
        fclose($pipesList[$i][0]);
    }

    $results = [];
    foreach ($procs as $i => $proc) {
        $stdout = (string) stream_get_contents($pipesList[$i][1]);
        $stderr = (string) stream_get_contents($pipesList[$i][2]);
        fclose($pipesList[$i][1]);
        fclose($pipesList[$i][2]);
        $exit = proc_close($proc);
        $decoded = json_decode(trim($stdout), true);
        $results[$i] = ['exit' => $exit, 'stdout' => trim($stdout), 'stderr' => trim($stderr), 'json' => is_array($decoded) ? $decoded : null];
    }

    return $results;
}

$pdo = Database::connect(require $projectRoot . '/config/database.php');
$usersBefore = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

// Apply migration 004 safely if not applied yet
echo "=== 1. MIGRATION 004 ===\n";
$resCols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_reservations'")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('confirmed_at', $resCols, true)) {
    $migSql = (string) file_get_contents($projectRoot . '/database/migrations/004_update_reservations_and_order_statuses.sql');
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
}
$resColsAfter = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_reservations'")->fetchAll(PDO::FETCH_COLUMN);
$orderStatusType = (string) $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'order_status'")->fetchColumn();
check(in_array('reserved_at', $resColsAfter, true) && in_array('released_at', $resColsAfter, true) && in_array('confirmed_at', $resColsAfter, true), 'stock_reservations audit columns present');
check(str_contains($orderStatusType, 'manual_resolution'), 'orders.order_status supports manual_resolution');

// Cleanup helper
$testEmails = ['s6-u1@example.invalid', 's6-u2@example.invalid'];
$testSkus = ['TC-S6-ONE', 'TC-S6-FIVE', 'TC-S6-MA', 'TC-S6-MB', 'TC-S6-EXP', 'TC-S6-LATE-OK', 'TC-S6-LATE-NO'];
$cleanup = static function () use ($pdo, $testEmails, $testSkus): void {
    $pdo->prepare("DELETE FROM webhook_events WHERE event_id LIKE 'evt_s6_%'")->execute();
    $ph = implode(',', array_fill(0, count($testEmails), '?'));
    $uStmt = $pdo->prepare("SELECT id FROM users WHERE email IN ({$ph})");
    $uStmt->execute($testEmails);
    foreach ($uStmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        $oStmt = $pdo->prepare('SELECT id FROM orders WHERE user_id = ?');
        $oStmt->execute([(int) $uid]);
        foreach ($oStmt->fetchAll(PDO::FETCH_COLUMN) as $oid) {
            $pdo->prepare('DELETE FROM stock_reservations WHERE order_id = ?')->execute([(int) $oid]);
            $pdo->prepare('DELETE FROM payments WHERE order_id = ?')->execute([(int) $oid]);
            $pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([(int) $oid]);
            $pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([(int) $oid]);
        }
        $cStmt = $pdo->prepare('SELECT id FROM carts WHERE user_id = ?');
        $cStmt->execute([(int) $uid]);
        foreach ($cStmt->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ?')->execute([(int) $cid]);
            $pdo->prepare('DELETE FROM carts WHERE id = ?')->execute([(int) $cid]);
        }
    }
    $pdo->prepare("DELETE FROM users WHERE email IN ({$ph})")->execute($testEmails);
    $sPh = implode(',', array_fill(0, count($testSkus), '?'));
    $pdo->prepare("DELETE FROM product_variants WHERE sku IN ({$sPh})")->execute($testSkus);
    $pdo->prepare("DELETE FROM products WHERE slug = 'step6-test-gear'")->execute();
};
$cleanup();

try {
    // Seed temporary test users + product + variants (never touches existing accounts or seeded products!)
    $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')->execute(['S6 U1', 's6-u1@example.invalid', password_hash('pw', PASSWORD_DEFAULT), 'customer']);
    $u1 = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')->execute(['S6 U2', 's6-u2@example.invalid', password_hash('pw', PASSWORD_DEFAULT), 'customer']);
    $u2 = (int) $pdo->lastInsertId();

    $pdo->prepare("INSERT INTO products (name, slug, category, base_price, is_active) VALUES ('S6 Test Gear', 'step6-test-gear', 'Test', '1000.00', 1)")->execute();
    $prodId = (int) $pdo->lastInsertId();

    $addVar = static function (string $sku, int $stock) use ($pdo, $prodId): int {
        $pdo->prepare("INSERT INTO product_variants (product_id, sku, variant_name, attributes, price, stock_quantity, reserved_quantity, is_active) VALUES (?, ?, ?, '{}', '1000.00', ?, 0, 1)")
            ->execute([$prodId, $sku, $sku, $stock]);
        return (int) $pdo->lastInsertId();
    };
    $vOne = $addVar('TC-S6-ONE', 1);
    $vFive = $addVar('TC-S6-FIVE', 5);
    $vMa = $addVar('TC-S6-MA', 3);
    $vMb = $addVar('TC-S6-MB', 3);
    $vExp = $addVar('TC-S6-EXP', 2);
    $vLateOk = $addVar('TC-S6-LATE-OK', 2);
    $vLateNo = $addVar('TC-S6-LATE-NO', 1);

    $php = PHP_BINARY;
    $worker = __DIR__ . '/workers/reserve_worker.php';
    $expiryScript = $projectRoot . '/scripts/expire_reservations.php';

    // --- Scenario A: 1 remaining item, 2 concurrent buyers ---
    echo "\n=== 2. CONCURRENCY SCENARIO A: 1 ITEM, 2 BUYERS ===\n";
    $startA = microtime(true) + 0.5;
    $resA = runConcurrent([
        [$php, $worker, (string) $u1, json_encode([['variant_id' => $vOne, 'quantity' => 1]]), (string) $startA],
        [$php, $worker, (string) $u2, json_encode([['variant_id' => $vOne, 'quantity' => 1]]), (string) $startA],
    ]);
    $okA = count(array_filter($resA, static fn (array $r): bool => ($r['json']['ok'] ?? false) === true));
    $failA = count(array_filter($resA, static fn (array $r): bool => ($r['json']['status'] ?? 0) === 409));
    $rowOne = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vOne}")->fetch(PDO::FETCH_ASSOC);
    check($okA === 1 && $failA === 1, 'Exactly one buyer reserves the last item; other receives 409', "ok={$okA}, fail409={$failA}");
    check((int) $rowOne['stock_quantity'] === 1 && (int) $rowOne['reserved_quantity'] === 1, 'No oversell: stock=1, reserved=1, available=0');

    // --- Scenario B: 5 available items, concurrent 3 + 2 ---
    echo "\n=== 3. CONCURRENCY SCENARIO B: 5 ITEMS, 3 + 2 ===\n";
    $startB = microtime(true) + 0.5;
    $resB = runConcurrent([
        [$php, $worker, (string) $u1, json_encode([['variant_id' => $vFive, 'quantity' => 3]]), (string) $startB],
        [$php, $worker, (string) $u2, json_encode([['variant_id' => $vFive, 'quantity' => 2]]), (string) $startB],
    ]);
    $okB = count(array_filter($resB, static fn (array $r): bool => ($r['json']['ok'] ?? false) === true));
    $rowFive = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vFive}")->fetch(PDO::FETCH_ASSOC);
    check($okB === 2 && (int) $rowFive['stock_quantity'] === 5 && (int) $rowFive['reserved_quantity'] === 5, 'Both 3 and 2 succeed; available=0', "ok={$okB}, reserved={$rowFive['reserved_quantity']}");

    // --- Scenario H: Concurrent multi-variant reservations in opposite order (no deadlock) ---
    echo "\n=== 4. CONCURRENCY SCENARIO H: MULTI-VARIANT OPPOSITE ORDER ===\n";
    $startH = microtime(true) + 0.5;
    $resH = runConcurrent([
        [$php, $worker, (string) $u1, json_encode([['variant_id' => $vMa, 'quantity' => 2], ['variant_id' => $vMb, 'quantity' => 1]]), (string) $startH],
        [$php, $worker, (string) $u2, json_encode([['variant_id' => $vMb, 'quantity' => 2], ['variant_id' => $vMa, 'quantity' => 1]]), (string) $startH],
    ]);
    $okH = count(array_filter($resH, static fn (array $r): bool => ($r['json']['ok'] ?? false) === true));
    $rowMa = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vMa}")->fetch(PDO::FETCH_ASSOC);
    $rowMb = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vMb}")->fetch(PDO::FETCH_ASSOC);
    check($okH === 2 && (int) $rowMa['reserved_quantity'] === 3 && (int) $rowMb['reserved_quantity'] === 3, 'Opposite-order multi-variant reservations succeed deadlock-free', "ma_res={$rowMa['reserved_quantity']}, mb_res={$rowMb['reserved_quantity']}");

    // --- Scenario C & D: Expiry + duplicate/concurrent expiry execution ---
    echo "\n=== 5. SCENARIOS C & D: EXPIRY & DUPLICATE/CONCURRENT EXPIRY ===\n";
    $orderRepo = new OrderRepository($pdo);
    $paymentRepo = new PaymentRepository($pdo);
    $cartRepo = new CartRepository($pdo);
    $resRepo = new StockReservationRepository($pdo);
    $invService = new InventoryReservationService($pdo, $resRepo, $orderRepo);
    $cartService = new CartService($cartRepo);
    $orderService = new OrderService($pdo, $orderRepo, $paymentRepo, $cartService, $invService);
    $mockGw = new MockStep6Gateway();
    $payService = new PaymentService($pdo, $orderRepo, $paymentRepo, $cartRepo, $mockGw, $invService);

    $cartId1 = $cartRepo->findOrCreateCartId($u1);
    $cartRepo->clearUserCart($cartId1);
    $cartRepo->setUserItemQuantity($cartId1, $vExp, 2);
    Session::start();
    Session::set('user', ['id' => $u1, 'name' => 'S6 U1', 'email' => 's6-u1@example.invalid', 'role' => 'customer']);
    $expOrder = $orderService->createPendingOrderFromCart($u1, ['shipping_name' => 'S6 U1', 'shipping_phone' => '9876543210', 'shipping_address_line' => '123 Road', 'shipping_city' => 'BLR', 'shipping_state' => 'KA', 'shipping_postal_code' => '560001']);
    $expOrderId = (int) $expOrder['order']['id'];
    $pdo->prepare("UPDATE stock_reservations SET expires_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE order_id = ?")->execute([$expOrderId]);

    // Run TWO expiry CLI processes concurrently + a third time sequentially
    $expRuns = runConcurrent([
        [$php, $expiryScript],
        [$php, $expiryScript],
    ]);
    $expRun3 = runConcurrent([[$php, $expiryScript]]);
    $rowExp = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vExp}")->fetch(PDO::FETCH_ASSOC);
    $expResRow = $resRepo->findByOrderId($expOrderId)[0];
    $expOrderAfter = $orderRepo->findById($expOrderId);
    check((int) $rowExp['reserved_quantity'] === 0 && (int) $rowExp['stock_quantity'] === 2, 'Concurrent + duplicate expiry releases stock exactly once');
    check($expResRow->status === 'expired' && $expResRow->releasedAt !== null && $expOrderAfter['order_status'] === 'cancelled', 'Reservation marked expired with released_at; order cancelled');

    // --- Scenario E & G: Payment before expiry + duplicate webhook ---
    echo "\n=== 6. SCENARIOS E & G: PAYMENT BEFORE EXPIRY & DUPLICATE WEBHOOK ===\n";
    $cartRepo->clearUserCart($cartId1);
    $cartRepo->setUserItemQuantity($cartId1, $vExp, 1);
    $paidOrder = $orderService->createPendingOrderFromCart($u1, ['shipping_name' => 'S6 U1', 'shipping_phone' => '9876543210', 'shipping_address_line' => '123 Road', 'shipping_city' => 'BLR', 'shipping_state' => 'KA', 'shipping_postal_code' => '560001']);
    $paidOrderId = (int) $paidOrder['order']['id'];
    $paidOrderNum = (string) $paidOrder['order']['order_number'];
    $rzpPaidOrder = (string) $payService->createOrReuseRazorpayOrder($paidOrderId, $u1)['data']['razorpay_order_id'];
    $mockGw->payments['pay_S6_OK'] = ['id' => 'pay_S6_OK', 'order_id' => $rzpPaidOrder, 'amount' => 100000, 'currency' => 'INR', 'status' => 'captured'];
    $vOk = $payService->verifyCheckoutCallback($u1, $paidOrderNum, $rzpPaidOrder, 'pay_S6_OK', $mockGw->signPay($rzpPaidOrder, 'pay_S6_OK'));
    $rowPaidVar = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vExp}")->fetch(PDO::FETCH_ASSOC);
    $paidResRow = $resRepo->findByOrderId($paidOrderId)[0];
    check($vOk['ok'] && $paidResRow->status === 'confirmed' && $paidResRow->confirmedAt !== null && (int) $rowPaidVar['stock_quantity'] === 1 && (int) $rowPaidVar['reserved_quantity'] === 0, 'Payment confirms reservation and deducts physical stock once');

    // Backdate confirmed reservation and run expiry -> must NOT release!
    $pdo->prepare("UPDATE stock_reservations SET expires_at = DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE order_id = ?")->execute([$paidOrderId]);
    runConcurrent([[$php, $expiryScript]]);
    $rowPaidAfterExp = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vExp}")->fetch(PDO::FETCH_ASSOC);
    check((int) $rowPaidAfterExp['stock_quantity'] === 1 && $resRepo->findByOrderId($paidOrderId)[0]->status === 'confirmed', 'Expiry ignores already-confirmed reservation');

    // Duplicate webhook must NOT double-deduct stock
    $whBody = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_S6_OK', 'order_id' => $rzpPaidOrder, 'status' => 'captured']]]]);
    $payService->handleWebhook($whBody, $mockGw->signWh($whBody), 'evt_s6_dup1');
    $payService->handleWebhook($whBody, $mockGw->signWh($whBody), 'evt_s6_dup1');
    $rowAfterDupWh = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vExp}")->fetch(PDO::FETCH_ASSOC);
    check((int) $rowAfterDupWh['stock_quantity'] === 1 && (int) $rowAfterDupWh['reserved_quantity'] === 0, 'Duplicate webhook does not repeat confirmation or deduct stock twice');

    // --- Scenario F1: Late payment after expiry (stock available) ---
    echo "\n=== 7. SCENARIO F1: LATE PAYMENT AFTER EXPIRY (STOCK AVAILABLE) ===\n";
    $cartRepo->clearUserCart($cartId1);
    $cartRepo->setUserItemQuantity($cartId1, $vLateOk, 1);
    $lateOkOrd = $orderService->createPendingOrderFromCart($u1, ['shipping_name' => 'S6 U1', 'shipping_phone' => '9876543210', 'shipping_address_line' => '123 Road', 'shipping_city' => 'BLR', 'shipping_state' => 'KA', 'shipping_postal_code' => '560001']);
    $lateOkId = (int) $lateOkOrd['order']['id'];
    $rzpLateOk = (string) $payService->createOrReuseRazorpayOrder($lateOkId, $u1)['data']['razorpay_order_id'];
    $pdo->prepare("UPDATE stock_reservations SET expires_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE order_id = ?")->execute([$lateOkId]);
    runConcurrent([[$php, $expiryScript]]);
    check($resRepo->findByOrderId($lateOkId)[0]->status === 'expired', 'Late-OK reservation expired before webhook');

    $whLateOk = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_S6_LATEOK', 'order_id' => $rzpLateOk, 'status' => 'captured']]]]);
    $payService->handleWebhook($whLateOk, $mockGw->signWh($whLateOk), 'evt_s6_late_ok');
    $lateOkAfter = $orderRepo->findById($lateOkId);
    $varLateOk = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vLateOk}")->fetch(PDO::FETCH_ASSOC);
    check($lateOkAfter['payment_status'] === 'paid' && $lateOkAfter['order_status'] === 'confirmed' && $resRepo->findByOrderId($lateOkId)[0]->status === 'confirmed' && (int) $varLateOk['stock_quantity'] === 1, 'Late payment with available stock safely reacquires and confirms order');

    // --- Scenario F2: Late payment after expiry (stock UNAVAILABLE) ---
    echo "\n=== 8. SCENARIO F2: LATE PAYMENT AFTER EXPIRY (STOCK UNAVAILABLE) ===\n";
    $cartRepo->clearUserCart($cartId1);
    $cartRepo->setUserItemQuantity($cartId1, $vLateNo, 1);
    $lateNoOrd = $orderService->createPendingOrderFromCart($u1, ['shipping_name' => 'S6 U1', 'shipping_phone' => '9876543210', 'shipping_address_line' => '123 Road', 'shipping_city' => 'BLR', 'shipping_state' => 'KA', 'shipping_postal_code' => '560001']);
    $lateNoId = (int) $lateNoOrd['order']['id'];
    $rzpLateNo = (string) $payService->createOrReuseRazorpayOrder($lateNoId, $u1)['data']['razorpay_order_id'];
    $pdo->prepare("UPDATE stock_reservations SET expires_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE order_id = ?")->execute([$lateNoId]);
    runConcurrent([[$php, $expiryScript]]);

    // Another buyer reserves the last remaining unit
    $cartId2 = $cartRepo->findOrCreateCartId($u2);
    $cartRepo->clearUserCart($cartId2);
    $cartRepo->setUserItemQuantity($cartId2, $vLateNo, 1);
    Session::set('user', ['id' => $u2, 'name' => 'S6 U2', 'email' => 's6-u2@example.invalid', 'role' => 'customer']);
    $orderService->createPendingOrderFromCart($u2, ['shipping_name' => 'S6 U2', 'shipping_phone' => '9876543210', 'shipping_address_line' => '123 Road', 'shipping_city' => 'BLR', 'shipping_state' => 'KA', 'shipping_postal_code' => '560001']);

    $whLateNo = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_S6_LATENO', 'order_id' => $rzpLateNo, 'status' => 'captured']]]]);
    $payService->handleWebhook($whLateNo, $mockGw->signWh($whLateNo), 'evt_s6_late_no');
    $lateNoAfter = $orderRepo->findById($lateNoId);
    $varLateNo = $pdo->query("SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = {$vLateNo}")->fetch(PDO::FETCH_ASSOC);
    $payRowLateNo = $paymentRepo->findByGatewayPaymentId('razorpay', 'pay_S6_LATENO');
    check($lateNoAfter['payment_status'] === 'paid' && $lateNoAfter['order_status'] === 'manual_resolution', 'Late payment without stock flags order for manual_resolution');
    check($payRowLateNo !== null && $payRowLateNo['status'] === 'captured' && (int) $payRowLateNo['signature_verified'] === 1, 'Successful late payment safely preserved in payments table');
    check((int) $varLateNo['stock_quantity'] === 1 && (int) $varLateNo['reserved_quantity'] === 1, 'Stock never decremented below zero or stolen from active hold');

    // --- HTTP Guard Check for scripts/expire_reservations.php ---
    echo "\n=== 9. HTTP GUARD FOR expire_reservations.php ===\n";
    $devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$sProc = proc_open([$php, '-S', '127.0.0.1:8099', $expiryScript], [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']], $sPipes);
    try {
        usleep(500000);
        $ch = curl_init('http://127.0.0.1:8099/');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $body = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        check($status === 403 && str_contains($body, 'command line'), 'HTTP access to scripts/expire_reservations.php returns 403');
    } finally {
        if (is_resource($sProc)) {
            proc_terminate($sProc);
            proc_close($sProc);
        }
    }
} finally {
    $cleanup();
}

echo "\n=== 10. CLEANUP VERIFICATION ===\n";
$usersAfter = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$ordersAfter = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$resAfter = (int) $pdo->query('SELECT COUNT(*) FROM stock_reservations')->fetchColumn();
check($usersAfter === $usersBefore && $ordersAfter === 0 && $resAfter === 0, 'All synthetic Step 6 test records cleaned up', "users={$usersAfter}, orders={$ordersAfter}, reservations={$resAfter}");

echo "\nSUMMARY: PASSED={$passed}, FAILED={$failed}\n";
exit($failed === 0 ? 0 : 1);
