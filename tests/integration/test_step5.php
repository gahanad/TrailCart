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
use TrailCart\Services\CartService;
use TrailCart\Services\OrderService;
use TrailCart\Services\PaymentGatewayInterface;
use TrailCart\Services\PaymentService;
use TrailCart\Services\RazorpayGateway;

class MockRazorpayGateway implements PaymentGatewayInterface
{
    public bool $failCreateOrder = false;
    public int $createOrderCalls = 0;
    /** @var array<string, array<string, mixed>> */
    public array $mockPayments = [];

    public function __construct(
        private string $keyId = 'rzp_test_MOCKKEY123456',
        private string $keySecret = 'mock_test_secret_xyz',
        private string $webhookSecret = 'mock_webhook_secret_abc'
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->keyId !== '' && $this->keySecret !== '';
    }

    public function getPublicKeyId(): string
    {
        return $this->keyId;
    }

    public function createOrder(int $amountPaise, string $currency, string $receipt, array $notes = []): array
    {
        $this->createOrderCalls++;
        if ($this->failCreateOrder) {
            return ['ok' => false, 'error' => 'Simulated Razorpay API failure'];
        }

        return [
            'ok' => true,
            'id' => 'order_MOCK' . $this->createOrderCalls . 'ABC',
            'amount' => $amountPaise,
            'currency' => $currency,
            'status' => 'created',
        ];
    }

    public function fetchPayment(string $paymentId): array
    {
        if (!isset($this->mockPayments[$paymentId])) {
            return ['ok' => false, 'error' => 'Mock payment not found'];
        }

        return ['ok' => true] + $this->mockPayments[$paymentId];
    }

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $this->keySecret), $signature);
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', $rawBody, $this->webhookSecret), $signature);
    }

    public function signPayment(string $orderId, string $paymentId): string
    {
        return hash_hmac('sha256', $orderId . '|' . $paymentId, $this->keySecret);
    }

    public function signWebhook(string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, $this->webhookSecret);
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

/**
 * @return array{status: int, headers: array<string, list<string>>, body: string, json: ?array<string, mixed>}
 */
function httpReq(string $method, string $url, mixed $data = null, array &$jar = [], array $headersIn = [], bool $asJson = false): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

    $headers = $headersIn;
    if ($jar !== []) {
        $pairs = [];
        foreach ($jar as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }

    if ($data !== null) {
        if ($asJson) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($data) ? $data : json_encode($data));
            $headers[] = 'Content-Type: application/json';
        } else {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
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
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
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
            $kv = explode('=', trim(explode(';', $v)[0]), 2);
            if (count($kv) === 2) {
                if ($kv[1] === '' || stripos($v, 'max-age=0') !== false) {
                    unset($jar[$kv[0]]);
                } else {
                    $jar[$kv[0]] = $kv[1];
                }
            }
        }
    }

    $body = substr($raw, $hSize);
    $json = json_decode($body, true);

    return ['status' => $status, 'content_type' => $contentType, 'headers' => $parsed, 'body' => $body, 'json' => is_array($json) ? $json : null];
}

function getMetaCsrf(string $html): ?string
{
    return preg_match('/meta name="csrf-token" content="([a-f0-9]+)"/', $html, $m) ? $m[1] : null;
}

$pdo = Database::connect(require $projectRoot . '/config/database.php');
$usersBefore = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

// 1. Apply migration 003 safely (idempotent check first)
echo "=== 1. MIGRATION 003 (SNAPSHOT COLUMNS) ===\n";
$existingOrderCols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('shipping_name', $existingOrderCols, true)) {
    $migSql = (string) file_get_contents($projectRoot . '/database/migrations/003_add_checkout_snapshot_columns.sql');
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
$orderColsAfter = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'")->fetchAll(PDO::FETCH_COLUMN);
$itemColsAfter = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_items'")->fetchAll(PDO::FETCH_COLUMN);
check(in_array('shipping_name', $orderColsAfter, true) && in_array('shipping_postal_code', $orderColsAfter, true), 'orders table has delivery address snapshot columns');
check(in_array('variant_name', $itemColsAfter, true), 'order_items table has variant_name snapshot column');

// Cleanup helper
$testEmails = ['step5-owner@example.invalid', 'step5-other@example.invalid'];
$cleanup = static function () use ($pdo, $testEmails): void {
    $pdo->prepare("DELETE FROM webhook_events WHERE event_id LIKE 'evt_step5_%'")->execute();
    $ph = implode(',', array_fill(0, count($testEmails), '?'));
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email IN ({$ph})");
    $stmt->execute($testEmails);
    $uids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($uids as $uid) {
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
    $pdo->prepare("DELETE FROM login_attempts WHERE email IN ({$ph})")->execute($testEmails);
    $pdo->prepare("DELETE FROM users WHERE email IN ({$ph})")->execute($testEmails);
};
$cleanup();

$bp = $pdo->query("SELECT id, price, stock_quantity, reserved_quantity FROM product_variants WHERE sku = 'TC-BP-40L-OLV'")->fetch(PDO::FETCH_ASSOC);
$bpId = (int) $bp['id'];
$stockBefore = (int) $bp['stock_quantity'];
$reservedBefore = (int) $bp['reserved_quantity'];

$ownerPwd = 'Step5Own!'.bin2hex(random_bytes(4));
$otherPwd = 'Step5Oth!'.bin2hex(random_bytes(4));
$pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')->execute(['Step5 Owner', 'step5-owner@example.invalid', password_hash($ownerPwd, PASSWORD_DEFAULT), 'customer']);
$ownerId = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')->execute(['Step5 Other', 'step5-other@example.invalid', password_hash($otherPwd, PASSWORD_DEFAULT), 'customer']);
$otherId = (int) $pdo->lastInsertId();

// 2. Real RazorpayGateway safety checks (missing keys & live key rejection)
echo "\n=== 2. REAL RAZORPAY GATEWAY CONFIGURATION GUARDS ===\n";
$emptyGw = new RazorpayGateway(['key_id' => '', 'key_secret' => '', 'webhook_secret' => '']);
check(!$emptyGw->isConfigured(), 'Real RazorpayGateway reports unconfigured when env keys are empty');
$missingRes = $emptyGw->createOrder(10000, 'INR', 'TC-MISS-1');
check(!$missingRes['ok'] && str_contains($missingRes['error'] ?? '', 'not configured'), 'Missing credentials fail cleanly with helpful message');

$liveGw = new RazorpayGateway(['key_id' => 'rzp_live_ABC123', 'key_secret' => 'secret', 'webhook_secret' => 'wh']);
check(!$liveGw->isConfigured() && $liveGw->getPublicKeyId() === '', 'Real RazorpayGateway rejects rzp_live_ keys');
$liveRes = $liveGw->createOrder(10000, 'INR', 'TC-LIVE-1');
check(!$liveRes['ok'] && str_contains($liveRes['error'] ?? '', 'strictly disabled'), 'Live Razorpay key rejected on createOrder()');

// 3. Unit/Integration tests with MockRazorpayGateway
echo "\n=== 3. SERVICE TESTS WITH MOCKED RAZORPAY GATEWAY ===\n";
$orderRepo = new OrderRepository($pdo);
$paymentRepo = new PaymentRepository($pdo);
$cartRepo = new CartRepository($pdo);
$cartService = new CartService($cartRepo);
$orderService = new OrderService($pdo, $orderRepo, $paymentRepo, $cartService);
$mockGw = new MockRazorpayGateway();
$paymentService = new PaymentService($pdo, $orderRepo, $paymentRepo, $cartRepo, $mockGw);

// Simulate owner logged in for CartService
Session::start();
Session::set('user', ['id' => $ownerId, 'name' => 'Step5 Owner', 'email' => 'step5-owner@example.invalid', 'role' => 'customer']);

// Empty cart rejected
$validShipping = [
    'shipping_name' => 'Step5 Owner',
    'shipping_phone' => '+91 9876543210',
    'shipping_address_line' => '42 Ridgeview Road, Indiranagar',
    'shipping_city' => 'Bengaluru',
    'shipping_state' => 'Karnataka',
    'shipping_postal_code' => '560038',
    'total_amount' => '1.00', // malicious tampered field
    'unit_price' => '0.01',
];
check($orderService->createPendingOrderFromCart($ownerId, $validShipping)['status'] === 422, 'Empty cart checkout rejected (422)');

// Add 2 backpacks to owner's cart
$cartService->addItem($bpId, 2);

// Invalid shipping details rejected
$badShip = $orderService->createPendingOrderFromCart($ownerId, ['shipping_name' => 'A', 'shipping_phone' => 'bad', 'shipping_address_line' => '12', 'shipping_city' => '', 'shipping_state' => '', 'shipping_postal_code' => '!']);
check($badShip['status'] === 422 && count($badShip['errors'] ?? []) === 6, 'Invalid delivery details rejected with per-field errors (422)');

// Valid pending order creation (tampered price/total ignored!)
$created1 = $orderService->createPendingOrderFromCart($ownerId, $validShipping);
check($created1['ok'] === true && $created1['status'] === 201, 'Pending order created in transaction (201)');
$order1 = $created1['order'];
$order1Id = (int) $order1['id'];
$order1Num = (string) $order1['order_number'];
check($order1['total_amount'] === '6998.00' && $order1['payment_status'] === 'pending' && $order1['order_status'] === 'pending', 'Tampered price ignored; server calculated 6998.00 pending');

$items1 = $orderRepo->getOrderItems($order1Id);
check(count($items1) === 1 && $items1[0]['product_name'] === 'Trekking Backpack' && $items1[0]['variant_name'] === '40L - Olive Green' && $items1[0]['sku'] === 'TC-BP-40L-OLV' && $items1[0]['line_total'] === '6998.00', 'order_items snapshot saved accurately');

// Stock MUST NOT be decremented in Step 5
$stockMid = (int) $pdo->query("SELECT stock_quantity FROM product_variants WHERE id = {$bpId}")->fetchColumn();
check($stockMid === $stockBefore, 'Stock not decremented or reserved in Step 5');

// Razorpay API failure handling
$mockGw->failCreateOrder = true;
$apiFail = $paymentService->createOrReuseRazorpayOrder($order1Id, $ownerId);
check(!$apiFail['ok'] && $apiFail['status'] === 502, 'Razorpay API failure handled cleanly (502)');
$mockGw->failCreateOrder = false;

// Create Razorpay order with exact paise (699800)
$rzpCreate1 = $paymentService->createOrReuseRazorpayOrder($order1Id, $ownerId);
check($rzpCreate1['ok'] && $rzpCreate1['data']['amount'] === 699800 && $rzpCreate1['data']['currency'] === 'INR', 'Razorpay order created with exact paise amount (699800)');
$rzpOrder1 = (string) $rzpCreate1['data']['razorpay_order_id'];
$callsAfterFirst = $mockGw->createOrderCalls;

// Reusing pending Razorpay order prevents duplicates
$rzpReuse = $paymentService->createOrReuseRazorpayOrder($order1Id, $ownerId);
check($rzpReuse['ok'] && $rzpReuse['data']['razorpay_order_id'] === $rzpOrder1 && $mockGw->createOrderCalls === $callsAfterFirst, 'Pending Razorpay order reused without duplicate API calls');

// Order still pending after Razorpay order creation
check($orderRepo->findById($order1Id)['payment_status'] === 'pending', 'Order remains pending after Razorpay order creation');

// Cart still intact before payment verified
check($cartService->getCartItemCount() === 2, 'Cart remains intact before payment verification');

// Invalid payment signature rejected
$badSig = $paymentService->verifyCheckoutCallback($ownerId, $order1Num, $rzpOrder1, 'pay_MOCK001', 'invalid_sig');
check(!$badSig['ok'] && $badSig['status'] === 400, 'Invalid payment signature rejected (400)');

// Wrong Razorpay order ID rejected
$wrongOrder = $paymentService->verifyCheckoutCallback($ownerId, $order1Num, 'order_WRONG999', 'pay_MOCK001', $mockGw->signPayment('order_WRONG999', 'pay_MOCK001'));
check(!$wrongOrder['ok'] && $wrongOrder['status'] === 400, 'Wrong Razorpay order ID rejected (400)');

// Valid signature + captured payment -> paid & confirmed & cart cleared
$mockGw->mockPayments['pay_MOCK001'] = [
    'id' => 'pay_MOCK001',
    'order_id' => $rzpOrder1,
    'amount' => 699800,
    'currency' => 'INR',
    'status' => 'captured',
];
$okVerify = $paymentService->verifyCheckoutCallback($ownerId, $order1Num, $rzpOrder1, 'pay_MOCK001', $mockGw->signPayment($rzpOrder1, 'pay_MOCK001'));
check($okVerify['ok'] && $okVerify['payment_status'] === 'paid' && $okVerify['order_status'] === 'confirmed', 'Valid signature & captured fetch marks order paid/confirmed');
check($cartService->getCartItemCount() === 0, 'Cart cleared after verified successful payment');

// Duplicate payment callback handled idempotently
$dupVerify = $paymentService->verifyCheckoutCallback($ownerId, $order1Num, $rzpOrder1, 'pay_MOCK001', $mockGw->signPayment($rzpOrder1, 'pay_MOCK001'));
check($dupVerify['ok'] && ($dupVerify['already_paid'] ?? false) === true, 'Duplicate payment callback handled idempotently');

// Second order for payment ID reuse, failure, pending, and webhook tests
$cartService->addItem($bpId, 1);
$created2 = $orderService->createPendingOrderFromCart($ownerId, $validShipping);
$order2Id = (int) $created2['order']['id'];
$order2Num = (string) $created2['order']['order_number'];
$rzpOrder2 = (string) $paymentService->createOrReuseRazorpayOrder($order2Id, $ownerId)['data']['razorpay_order_id'];

// Payment ID reuse across different orders rejected (409)
$reusePay = $paymentService->verifyCheckoutCallback($ownerId, $order2Num, $rzpOrder2, 'pay_MOCK001', $mockGw->signPayment($rzpOrder2, 'pay_MOCK001'));
check(!$reusePay['ok'] && $reusePay['status'] === 409, 'Payment ID reuse across different orders rejected (409)');

// Payment failure handling
$failRec = $paymentService->recordPaymentFailure($ownerId, $order2Num, $rzpOrder2);
check($failRec['ok'] && $orderRepo->findById($order2Id)['payment_status'] === 'failed', 'Payment failure recorded separately without marking paid');

// Webhook: invalid signature rejected (401)
$whBody = json_encode([
    'event' => 'payment.captured',
    'payload' => ['payment' => ['entity' => ['id' => 'pay_MOCK002', 'order_id' => $rzpOrder2, 'amount' => 349900, 'currency' => 'INR', 'status' => 'captured']]],
]);
$whBad = $paymentService->handleWebhook($whBody, 'bad_signature', 'evt_step5_001');
check(!$whBad['ok'] && $whBad['status'] === 401, 'Invalid webhook signature rejected (401)');

// Webhook: valid signature processes captured event
$whOk = $paymentService->handleWebhook($whBody, $mockGw->signWebhook($whBody), 'evt_step5_001');
check($whOk['ok'] && $orderRepo->findById($order2Id)['payment_status'] === 'paid', 'Valid webhook marks order paid/confirmed');

// Webhook: duplicate delivery acknowledged idempotently
$whDup = $paymentService->handleWebhook($whBody, $mockGw->signWebhook($whBody), 'evt_step5_001');
check($whDup['ok'] && ($whDup['duplicate'] ?? false) === true, 'Duplicate webhook delivery ignored idempotently');

// Webhook: late payment.failed must NOT downgrade already-paid order
$whLateFail = json_encode([
    'event' => 'payment.failed',
    'payload' => ['payment' => ['entity' => ['id' => 'pay_MOCK002', 'order_id' => $rzpOrder2, 'status' => 'failed']]],
]);
$paymentService->handleWebhook($whLateFail, $mockGw->signWebhook($whLateFail), 'evt_step5_002');
check($orderRepo->findById($order2Id)['payment_status'] === 'paid', 'Late payment.failed webhook does not downgrade paid order');

// Ownership check
check($orderService->getOrderForViewer($order1Num, $otherId, false)['status'] === 403, 'Unauthorized user denied access to another user order (403)');
check($orderService->getOrderForViewer($order1Num, $ownerId, false)['status'] === 200, 'Order owner can view order (200)');

// 4. Live HTTP tests (guest redirect + intended destination, CSRF, order ownership, webhook signature, checkout JS)
echo "\n=== 4. LIVE HTTP CHECKOUT, REDIRECT, OWNERSHIP & WEBHOOK TESTS ===\n";
$php = PHP_BINARY;
$prepend = __DIR__ . '/env_prepend.php';
$router = __DIR__ . '/ci_router.php';
$devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$proc = proc_open(
    [$php, '-S', '127.0.0.1:8098', '-t', $projectRoot . '/public', $router],
    [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']],
    $pipes
);

try {
    usleep(700000);
    $base = 'http://127.0.0.1:8098';

    // Guest visiting /checkout redirects to /login and preserves intended destination
    $gJar = [];
    $guestCo = httpReq('GET', $base . '/checkout', null, $gJar);
    check($guestCo['status'] === 302 && ($guestCo['headers']['location'][0] ?? '') === '/login', 'Guest GET /checkout redirects to /login');

    $loginPage = httpReq('GET', $base . '/login', null, $gJar);
    $lCsrf = getMetaCsrf($loginPage['body']);
    $loginRedir = httpReq('POST', $base . '/login', ['_csrf_token' => $lCsrf, 'email' => 'step5-owner@example.invalid', 'password' => $ownerPwd], $gJar);
    check($loginRedir['status'] === 302 && ($loginRedir['headers']['location'][0] ?? '') === '/checkout', 'Login redirects back to intended /checkout URL');

    $authCo = httpReq('GET', $base . '/checkout', null, $gJar);
    check($authCo['status'] === 200 && str_contains($authCo['body'], 'Checkout'), 'Authenticated GET /checkout returns 200');

    // CSRF rejected on /api/checkout/orders
    $coCsrfBad = httpReq('POST', $base . '/api/checkout/orders', $validShipping, $gJar, ['X-CSRF-TOKEN: bad', 'Accept: application/json'], true);
    check($coCsrfBad['status'] === 419, 'POST /api/checkout/orders rejects invalid CSRF (419)');

    // Owner views order confirmation page
    $ownerOrderPage = httpReq('GET', $base . "/orders/{$order1Num}", null, $gJar);
    check($ownerOrderPage['status'] === 200 && str_contains($ownerOrderPage['body'], $order1Num) && str_contains($ownerOrderPage['body'], 'Payment Verified'), 'Owner GET /orders/{ref} shows confirmed order');

    // Other user gets 403 on owner's order
    $oJar = [];
    $oLogin = httpReq('GET', $base . '/login', null, $oJar);
    httpReq('POST', $base . '/login', ['_csrf_token' => getMetaCsrf($oLogin['body']), 'email' => 'step5-other@example.invalid', 'password' => $otherPwd], $oJar);
    $otherOrderPage = httpReq('GET', $base . "/orders/{$order1Num}", null, $oJar);
    check($otherOrderPage['status'] === 403, 'Unauthorized customer GET /orders/{ref} returns 403');

    // Webhook endpoint skips CSRF and rejects missing/invalid signature with 401
    $dummyJar = [];
    $whHttp = httpReq('POST', $base . '/api/webhooks/razorpay', ['event' => 'payment.captured'], $dummyJar, ['X-Razorpay-Signature: bad'], true);
    check($whHttp['status'] === 401, 'POST /api/webhooks/razorpay bypasses CSRF and rejects invalid signature (401)');

    // Checkout JS asset served cleanly
    $emptyJar = [];
    $coJs = httpReq('GET', $base . '/assets/js/checkout.js', null, $emptyJar);
    check($coJs['status'] === 200 && str_contains(strtolower($coJs['content_type'] ?? ''), 'javascript'), 'GET /assets/js/checkout.js served with JS MIME');
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    $cleanup();
    $pdo->prepare('UPDATE product_variants SET stock_quantity = ?, reserved_quantity = ? WHERE id = ?')->execute([$stockBefore, $reservedBefore, $bpId]);
}

echo "\n=== 5. CLEANUP CHECK ===\n";
$usersAfter = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$ordersAfter = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$paymentsAfter = (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn();
$webhooksAfter = (int) $pdo->query('SELECT COUNT(*) FROM webhook_events')->fetchColumn();
check($usersAfter === $usersBefore && $ordersAfter === 0 && $paymentsAfter === 0 && $webhooksAfter === 0, 'All synthetic Step 5 test data cleaned up', "users={$usersAfter}, orders={$ordersAfter}, payments={$paymentsAfter}, webhooks={$webhooksAfter}");

echo "\nSUMMARY: PASSED={$passed}, FAILED={$failed}\n";
exit($failed === 0 ? 0 : 1);
