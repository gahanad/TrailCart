<?php

declare(strict_types=1);

namespace TrailCart\Services;

use PDO;
use PDOException;
use TrailCart\Models\CartItem;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Repositories\PaymentRepository;
use TrailCart\Repositories\StockReservationRepository;

class OrderService
{
    private InventoryReservationService $reservationService;

    public function __construct(
        private readonly PDO $db,
        private readonly OrderRepository $orders,
        private readonly PaymentRepository $payments,
        private readonly CartService $cartService,
        ?InventoryReservationService $reservationService = null
    ) {
        $this->reservationService = $reservationService
            ?? new InventoryReservationService($db, new StockReservationRepository($db), $orders);
    }

    /**
     * @param array<string, mixed> $shippingInput
     * @return array{ok: bool, status: int, order?: array<string, mixed>, errors?: array<string, string>, error?: string}
     */
    public function createPendingOrderFromCart(int $userId, array $shippingInput): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'status' => 401, 'error' => 'Please sign in to place an order.'];
        }

        $shippingValidation = $this->validateShipping($shippingInput);
        if (!$shippingValidation['ok']) {
            return [
                'ok' => false,
                'status' => 422,
                'errors' => $shippingValidation['errors'],
                'error' => 'Please correct the delivery details below.',
            ];
        }

        $cart = $this->cartService->getCart();
        if ($cart->isEmpty()) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Your cart is empty. Add items before checking out.',
            ];
        }

        if ($cart->hasIssues) {
            $firstWarning = $cart->warnings[0] ?? 'One or more items in your cart are unavailable or exceed available stock.';
            return [
                'ok' => false,
                'status' => 409,
                'error' => $firstWarning,
            ];
        }

        $variantQuantities = [];
        foreach ($cart->items as $item) {
            $variantQuantities[$item->variantId] = $item->quantity;
        }
        ksort($variantQuantities, SORT_NUMERIC);

        $shipping = $shippingValidation['data'];
        $orderNumber = $this->generateOrderNumber();

        try {
            return InventoryReservationService::runWithDeadlockRetry(function () use (
                $userId,
                $orderNumber,
                $shipping,
                $variantQuantities
            ): array {
                $this->db->beginTransaction();
                try {
                    // Lock all relevant product_variants rows in strict ascending ID order
                    $lockResult = $this->reservationService->lockAndValidateAvailability($variantQuantities);
                    if (!$lockResult['ok']) {
                        $this->db->rollBack();
                        return [
                            'ok' => false,
                            'status' => $lockResult['status'],
                            'error' => $lockResult['error'] ?? 'Unable to reserve inventory.',
                        ];
                    }

                    $lockedVariants = $lockResult['variants'];
                    $subtotalPaise = 0;
                    $lineSnapshots = [];

                    foreach ($variantQuantities as $variantId => $qty) {
                        $row = $lockedVariants[$variantId];
                        $unitPaise = CartService::decimalToPaise((string) $row['price']);
                        $linePaise = $unitPaise * $qty;
                        $subtotalPaise += $linePaise;

                        $lineSnapshots[] = [
                            'variant_id' => $variantId,
                            'product_name' => (string) $row['product_name'],
                            'variant_name' => (string) $row['variant_name'],
                            'sku' => (string) $row['sku'],
                            'unit_price' => CartItem::formatDecimal($unitPaise),
                            'quantity' => $qty,
                            'line_total' => CartItem::formatDecimal($linePaise),
                        ];
                    }

                    $totalPaise = $subtotalPaise;
                    if ($totalPaise <= 0) {
                        $this->db->rollBack();
                        return [
                            'ok' => false,
                            'status' => 422,
                            'error' => 'Order total must be greater than zero.',
                        ];
                    }

                    $orderId = $this->orders->createOrder([
                        'user_id' => $userId,
                        'order_number' => $orderNumber,
                        'subtotal' => CartItem::formatDecimal($subtotalPaise),
                        'total_amount' => CartItem::formatDecimal($totalPaise),
                        'currency' => 'INR',
                        'shipping_name' => $shipping['shipping_name'],
                        'shipping_phone' => $shipping['shipping_phone'],
                        'shipping_address_line' => $shipping['shipping_address_line'],
                        'shipping_city' => $shipping['shipping_city'],
                        'shipping_state' => $shipping['shipping_state'],
                        'shipping_postal_code' => $shipping['shipping_postal_code'],
                    ]);

                    foreach ($lineSnapshots as $snapshot) {
                        $this->orders->createOrderItem(['order_id' => $orderId] + $snapshot);
                    }

                    if (!$this->reservationService->reserveForOrder($orderId, $variantQuantities)) {
                        $this->db->rollBack();
                        return [
                            'ok' => false,
                            'status' => 409,
                            'error' => 'Unable to reserve requested stock. Please review your cart.',
                        ];
                    }

                    $this->db->commit();

                    $created = $this->orders->findById($orderId);

                    return [
                        'ok' => true,
                        'status' => 201,
                        'order' => $created ?? ['id' => $orderId, 'order_number' => $orderNumber],
                    ];
                } catch (PDOException $e) {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                    throw $e;
                }
            });
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->logDatabaseError('create_order', $e);

            return [
                'ok' => false,
                'status' => 500,
                'error' => 'Unable to create your order right now. Please try again.',
            ];
        }
    }

    /**
     * @return array{ok: bool, status: int, order?: array<string, mixed>, items?: list<array<string, mixed>>, payment?: ?array<string, mixed>, error?: string}
     */
    public function getOrderForViewer(string $orderNumber, int $viewerUserId, bool $viewerIsAdmin): array
    {
        $cleanNumber = trim($orderNumber);
        if ($cleanNumber === '' || preg_match('/^[A-Za-z0-9\-]{4,40}$/', $cleanNumber) !== 1) {
            return ['ok' => false, 'status' => 404, 'error' => 'Order not found.'];
        }

        $order = $this->orders->findByOrderNumber($cleanNumber);
        if ($order === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Order not found.'];
        }

        if (!$viewerIsAdmin && (int) $order['user_id'] !== $viewerUserId) {
            return ['ok' => false, 'status' => 403, 'error' => 'You do not have permission to view this order.'];
        }

        $orderId = (int) $order['id'];

        return [
            'ok' => true,
            'status' => 200,
            'order' => $order,
            'items' => $this->orders->getOrderItems($orderId),
            'payment' => $this->payments->findLatestByOrderId($orderId),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, data?: array<string, string>, errors?: array<string, string>}
     */
    private function validateShipping(array $input): array
    {
        $name = trim((string) ($input['shipping_name'] ?? ''));
        $phone = trim((string) ($input['shipping_phone'] ?? ''));
        $address = trim((string) ($input['shipping_address_line'] ?? ''));
        $city = trim((string) ($input['shipping_city'] ?? ''));
        $state = trim((string) ($input['shipping_state'] ?? ''));
        $postalCode = trim((string) ($input['shipping_postal_code'] ?? ''));

        $errors = [];

        if ($name === '' || mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 120) {
            $errors['shipping_name'] = 'Full name must be between 2 and 120 characters.';
        }

        if ($phone === '' || preg_match('/^[0-9+\-\s()]{7,20}$/', $phone) !== 1) {
            $errors['shipping_phone'] = 'Please enter a valid phone number.';
        }

        if ($address === '' || mb_strlen($address, 'UTF-8') < 5 || mb_strlen($address, 'UTF-8') > 255) {
            $errors['shipping_address_line'] = 'Address line must be between 5 and 255 characters.';
        }

        if ($city === '' || mb_strlen($city, 'UTF-8') < 2 || mb_strlen($city, 'UTF-8') > 100) {
            $errors['shipping_city'] = 'City is required (2–100 characters).';
        }

        if ($state === '' || mb_strlen($state, 'UTF-8') < 2 || mb_strlen($state, 'UTF-8') > 100) {
            $errors['shipping_state'] = 'State is required (2–100 characters).';
        }

        if ($postalCode === '' || preg_match('/^[A-Za-z0-9\-\s]{4,20}$/', $postalCode) !== 1) {
            $errors['shipping_postal_code'] = 'Please enter a valid postal code.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        return [
            'ok' => true,
            'data' => [
                'shipping_name' => $name,
                'shipping_phone' => $phone,
                'shipping_address_line' => $address,
                'shipping_city' => $city,
                'shipping_state' => $state,
                'shipping_postal_code' => $postalCode,
            ],
        ];
    }

    private function generateOrderNumber(): string
    {
        return 'TC-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    private function logDatabaseError(string $context, PDOException $exception): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir) || !is_writable($logDir)) {
            return;
        }

        $line = sprintf("[%s] ORDER_DB_ERROR (%s): %s\n", date('Y-m-d H:i:s'), $context, $exception->getCode());
        @file_put_contents($logDir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
