<?php

declare(strict_types=1);

// CLI worker spawned concurrently by test_step6.php to exercise real MySQL row locking.
// Args: <userId> <jsonCartItems [{"variant_id":X,"quantity":Y}]> <startAtEpochMicro>

$projectRoot = dirname(__DIR__, 3);
require $projectRoot . '/vendor/autoload.php';
require dirname(__DIR__) . '/hydrate_env.php';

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

$userId = (int) ($argv[1] ?? 0);
$items = json_decode((string) ($argv[2] ?? '[]'), true);
$startAt = (float) ($argv[3] ?? 0.0);

if ($userId <= 0 || !is_array($items)) {
    echo json_encode(['ok' => false, 'status' => 400, 'error' => 'Bad worker args']);
    exit(1);
}

$pdo = Database::connect(require $projectRoot . '/config/database.php');
$cartRepo = new CartRepository($pdo);
$cartId = $cartRepo->findOrCreateCartId($userId);
$cartRepo->clearUserCart($cartId);
foreach ($items as $it) {
    $cartRepo->setUserItemQuantity($cartId, (int) $it['variant_id'], (int) $it['quantity']);
}

Session::start();
Session::set('user', ['id' => $userId, 'name' => 'Worker ' . $userId, 'email' => "w{$userId}@example.invalid", 'role' => 'customer']);

$orderService = new OrderService($pdo, new OrderRepository($pdo), new PaymentRepository($pdo), new CartService($cartRepo));

// Busy-wait briefly until shared start timestamp so both processes collide simultaneously
while (microtime(true) < $startAt) {
    usleep(1000);
}

$result = $orderService->createPendingOrderFromCart($userId, [
    'shipping_name' => 'Concurrent Hiker',
    'shipping_phone' => '+91 9876543210',
    'shipping_address_line' => '100 Summit Lane',
    'shipping_city' => 'Bengaluru',
    'shipping_state' => 'Karnataka',
    'shipping_postal_code' => '560001',
]);

echo json_encode([
    'ok' => $result['ok'],
    'status' => $result['status'],
    'order_id' => $result['order']['id'] ?? null,
    'order_number' => $result['order']['order_number'] ?? null,
    'error' => $result['error'] ?? null,
]);
