<?php

declare(strict_types=1);

namespace TrailCart\Services;

use PDO;
use PDOException;
use TrailCart\Repositories\CartRepository;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Repositories\PaymentRepository;
use TrailCart\Repositories\StockReservationRepository;

class PaymentService
{
    private InventoryReservationService $reservationService;

    public function __construct(
        private readonly PDO $db,
        private readonly OrderRepository $orders,
        private readonly PaymentRepository $payments,
        private readonly CartRepository $carts,
        private readonly PaymentGatewayInterface $gateway,
        ?InventoryReservationService $reservationService = null
    ) {
        $this->reservationService = $reservationService
            ?? new InventoryReservationService($db, new StockReservationRepository($db), $orders);
    }

    /**
     * Creates a Razorpay order for an unpaid TrailCart order, or safely reuses an
     * existing pending Razorpay order attempt to avoid duplicate gateway orders.
     *
     * @return array{ok: bool, status: int, data?: array<string, mixed>, error?: string}
     */
    public function createOrReuseRazorpayOrder(int $orderId, int $userId): array
    {
        $order = $this->orders->findById($orderId);
        if ($order === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Order not found.'];
        }

        if ((int) $order['user_id'] !== $userId) {
            return ['ok' => false, 'status' => 403, 'error' => 'You do not have permission to pay for this order.'];
        }

        if ((string) $order['payment_status'] === 'paid') {
            return ['ok' => false, 'status' => 409, 'error' => 'This order has already been paid.'];
        }

        $amountPaise = CartService::decimalToPaise((string) $order['total_amount']);
        if ($amountPaise <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid order amount.'];
        }

        $currency = strtoupper((string) ($order['currency'] ?? 'INR'));
        $orderNumber = (string) $order['order_number'];

        $reusable = $this->payments->findReusablePendingByOrderId($orderId, PaymentRepository::GATEWAY_RAZORPAY);
        if ($reusable !== null && $this->gateway->isConfigured()) {
            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'key_id' => $this->gateway->getPublicKeyId(),
                    'razorpay_order_id' => (string) $reusable['gateway_order_id'],
                    'amount' => $amountPaise,
                    'currency' => $currency,
                    'order_number' => $orderNumber,
                    'description' => 'TrailCart Order ' . $orderNumber,
                ],
            ];
        }

        $gatewayResult = $this->gateway->createOrder(
            $amountPaise,
            $currency,
            $orderNumber,
            ['order_number' => $orderNumber]
        );

        if (!$gatewayResult['ok']) {
            return [
                'ok' => false,
                'status' => 502,
                'error' => $gatewayResult['error'] ?? 'Unable to initialize Razorpay payment.',
            ];
        }

        $rzpOrderId = (string) $gatewayResult['id'];
        if ((int) $gatewayResult['amount'] !== $amountPaise || strtoupper((string) $gatewayResult['currency']) !== $currency) {
            return [
                'ok' => false,
                'status' => 502,
                'error' => 'Payment gateway returned mismatched order amount or currency.',
            ];
        }

        try {
            $this->payments->createPaymentAttempt(
                $orderId,
                PaymentRepository::GATEWAY_RAZORPAY,
                $rzpOrderId,
                (string) $order['total_amount'],
                $currency,
                'created'
            );
        } catch (PDOException $e) {
            $this->logError('create_payment_attempt', (string) $e->getCode());
            return ['ok' => false, 'status' => 500, 'error' => 'Unable to record payment attempt.'];
        }

        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'key_id' => $this->gateway->getPublicKeyId(),
                'razorpay_order_id' => $rzpOrderId,
                'amount' => $amountPaise,
                'currency' => $currency,
                'order_number' => $orderNumber,
                'description' => 'TrailCart Order ' . $orderNumber,
            ],
        ];
    }

    /**
     * Verifies Razorpay Checkout callback strictly server-side using HMAC-SHA256
     * and authoritative payment fetch from Razorpay.
     *
     * @return array{ok: bool, status: int, payment_status?: string, order_status?: string, message?: string, error?: string, already_paid?: bool}
     */
    public function verifyCheckoutCallback(
        int $userId,
        string $orderNumber,
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $signature
    ): array {
        $order = $this->orders->findByOrderNumber(trim($orderNumber));
        if ($order === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Order not found.'];
        }

        if ((int) $order['user_id'] !== $userId) {
            return ['ok' => false, 'status' => 403, 'error' => 'You do not have permission to verify this order.'];
        }

        if ($razorpayOrderId === '' || $razorpayPaymentId === '' || $signature === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'Missing payment verification details.'];
        }

        $orderId = (int) $order['id'];

        // Verify the payment attempt belongs to this TrailCart order
        $paymentRow = $this->payments->findByGatewayOrderId(PaymentRepository::GATEWAY_RAZORPAY, $razorpayOrderId);
        if ($paymentRow === null || (int) $paymentRow['order_id'] !== $orderId) {
            return ['ok' => false, 'status' => 400, 'error' => 'Razorpay order ID does not match this TrailCart order.'];
        }

        // Prevent a single Razorpay payment ID from being reused across different orders
        $existingByPaymentId = $this->payments->findByGatewayPaymentId(PaymentRepository::GATEWAY_RAZORPAY, $razorpayPaymentId);
        if ($existingByPaymentId !== null && (int) $existingByPaymentId['order_id'] !== $orderId) {
            return ['ok' => false, 'status' => 409, 'error' => 'This payment ID is already associated with another order.'];
        }

        // Verify HMAC-SHA256 signature with hash_equals()
        if (!$this->gateway->verifyPaymentSignature($razorpayOrderId, $razorpayPaymentId, $signature)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Payment signature verification failed.'];
        }

        // Idempotent handling for duplicate callback when already paid
        if ((string) $order['payment_status'] === 'paid') {
            return [
                'ok' => true,
                'status' => 200,
                'payment_status' => 'paid',
                'order_status' => (string) $order['order_status'],
                'already_paid' => true,
                'message' => 'Payment has already been verified.',
            ];
        }

        // Confirm authoritative amount, currency, order_id, and status from Razorpay
        $fetched = $this->gateway->fetchPayment($razorpayPaymentId);
        if (!$fetched['ok']) {
            return [
                'ok' => false,
                'status' => 502,
                'error' => $fetched['error'] ?? 'Unable to confirm payment status with Razorpay.',
            ];
        }

        $expectedPaise = CartService::decimalToPaise((string) $order['total_amount']);
        $expectedCurrency = strtoupper((string) ($order['currency'] ?? 'INR'));

        if ((string) $fetched['order_id'] !== $razorpayOrderId) {
            return ['ok' => false, 'status' => 400, 'error' => 'Payment does not belong to the expected Razorpay order.'];
        }

        if ((int) $fetched['amount'] !== $expectedPaise || strtoupper((string) $fetched['currency']) !== $expectedCurrency) {
            return ['ok' => false, 'status' => 400, 'error' => 'Verified payment amount or currency does not match the order.'];
        }

        $gatewayStatus = strtolower((string) $fetched['status']);
        $paymentId = (int) $paymentRow['id'];

        try {
            return InventoryReservationService::runWithDeadlockRetry(function () use (
                $orderId,
                $paymentId,
                $razorpayPaymentId,
                $gatewayStatus
            ): array {
                $this->db->beginTransaction();
                try {
                    $lockedOrder = $this->orders->lockByIdForUpdate($orderId);
                    if ($lockedOrder === null) {
                        $this->db->rollBack();
                        return ['ok' => false, 'status' => 404, 'error' => 'Order not found.'];
                    }

                    // Idempotent guard if concurrent webhook/callback already finalized this order
                    if ((string) $lockedOrder['payment_status'] === 'paid') {
                        $this->db->commit();
                        return [
                            'ok' => true,
                            'status' => 200,
                            'payment_status' => 'paid',
                            'order_status' => (string) $lockedOrder['order_status'],
                            'already_paid' => true,
                            'message' => 'Payment has already been verified.',
                        ];
                    }

                    if ($gatewayStatus === 'captured') {
                        $outcome = $this->confirmPaidOrderLocked($lockedOrder, $paymentId, $razorpayPaymentId);
                        $this->db->commit();

                        $isManual = $outcome['order_status'] === 'manual_resolution';

                        return [
                            'ok' => true,
                            'status' => 200,
                            'payment_status' => 'paid',
                            'order_status' => $outcome['order_status'],
                            'reservation_outcome' => $outcome['reservation_outcome'],
                            'message' => $isManual
                                ? 'Payment verified, but stock could not be re-allocated automatically. Flagged for manual resolution.'
                                : 'Payment verified and order confirmed.',
                        ];
                    }

                    if ($gatewayStatus === 'authorized') {
                        $this->payments->updatePaymentOutcome($paymentId, $razorpayPaymentId, 'authorized', true);
                        $this->orders->updateStatuses($orderId, 'authorized', (string) $lockedOrder['order_status']);
                        $this->db->commit();

                        return [
                            'ok' => true,
                            'status' => 200,
                            'payment_status' => 'authorized',
                            'order_status' => (string) $lockedOrder['order_status'],
                            'message' => 'Payment is authorized and awaiting capture.',
                        ];
                    }

                    if ($gatewayStatus === 'failed') {
                        $this->payments->updatePaymentOutcome($paymentId, $razorpayPaymentId, 'failed', true);
                        $this->orders->updateStatuses($orderId, 'failed', (string) $lockedOrder['order_status']);
                        $this->db->commit();

                        return [
                            'ok' => false,
                            'status' => 402,
                            'payment_status' => 'failed',
                            'order_status' => (string) $lockedOrder['order_status'],
                            'error' => 'Payment failed. You may retry payment from your order page.',
                        ];
                    }

                    $this->payments->updatePaymentOutcome($paymentId, $razorpayPaymentId, 'pending', true);
                    $this->db->commit();

                    return [
                        'ok' => true,
                        'status' => 200,
                        'payment_status' => 'pending',
                        'order_status' => (string) $lockedOrder['order_status'],
                        'message' => 'Payment is still pending confirmation.',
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
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return ['ok' => false, 'status' => 409, 'error' => 'This payment ID is already associated with another order.'];
            }
            $this->logError('verify_callback', (string) $e->getCode());
            return ['ok' => false, 'status' => 500, 'error' => 'Unable to finalize payment verification.'];
        }
    }

    /**
     * Records a client-reported cancellation/failure without ever marking an order paid.
     *
     * @return array{ok: bool, status: int, message?: string, error?: string}
     */
    public function recordPaymentFailure(
        int $userId,
        string $orderNumber,
        string $razorpayOrderId
    ): array {
        $order = $this->orders->findByOrderNumber(trim($orderNumber));
        if ($order === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Order not found.'];
        }

        if ((int) $order['user_id'] !== $userId) {
            return ['ok' => false, 'status' => 403, 'error' => 'Forbidden.'];
        }

        if (in_array((string) $order['payment_status'], ['paid', 'authorized'], true)) {
            return ['ok' => true, 'status' => 200, 'message' => 'Order status unchanged.'];
        }

        $paymentRow = $this->payments->findByGatewayOrderId(PaymentRepository::GATEWAY_RAZORPAY, $razorpayOrderId);
        if ($paymentRow !== null && (int) $paymentRow['order_id'] === (int) $order['id']) {
            $this->payments->updatePaymentOutcome((int) $paymentRow['id'], null, 'failed', false);
            $this->orders->updateStatuses((int) $order['id'], 'failed', 'pending');
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Payment attempt marked as failed.'];
    }

    /**
     * Handles incoming Razorpay webhooks using raw-body HMAC-SHA256 verification
     * and unique (gateway, event_id) idempotency tracking.
     *
     * @return array{ok: bool, status: int, message?: string, error?: string, duplicate?: bool}
     */
    public function handleWebhook(string $rawBody, string $signature, ?string $headerEventId = null): array
    {
        if (!$this->gateway->verifyWebhookSignature($rawBody, $signature)) {
            return ['ok' => false, 'status' => 401, 'error' => 'Invalid webhook signature.'];
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || !isset($payload['event']) || !is_string($payload['event'])) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid webhook payload.'];
        }

        $eventType = trim($payload['event']);
        $eventId = trim((string) ($headerEventId ?? ''));
        if ($eventId === '') {
            $eventId = 'sha256_' . hash('sha256', $rawBody);
        }
        $eventId = substr($eventId, 0, 120);

        $webhookRowId = $this->payments->recordWebhookEvent(
            PaymentRepository::GATEWAY_RAZORPAY,
            $eventId,
            $eventType,
            $rawBody
        );

        if ($webhookRowId === null) {
            return [
                'ok' => true,
                'status' => 200,
                'duplicate' => true,
                'message' => 'Webhook event already received.',
            ];
        }

        $supportedEvents = ['payment.authorized', 'payment.captured', 'payment.failed', 'order.paid'];
        if (!in_array($eventType, $supportedEvents, true)) {
            $this->payments->updateWebhookEventStatus($webhookRowId, 'ignored');
            return ['ok' => true, 'status' => 200, 'message' => 'Event ignored.'];
        }

        $paymentEntity = $payload['payload']['payment']['entity'] ?? null;
        $orderEntity = $payload['payload']['order']['entity'] ?? null;

        $rzpOrderId = is_array($paymentEntity) && isset($paymentEntity['order_id'])
            ? (string) $paymentEntity['order_id']
            : (is_array($orderEntity) && isset($orderEntity['id']) ? (string) $orderEntity['id'] : '');
        $rzpPaymentId = is_array($paymentEntity) && isset($paymentEntity['id'])
            ? (string) $paymentEntity['id']
            : null;

        if ($rzpOrderId === '') {
            $this->payments->updateWebhookEventStatus($webhookRowId, 'ignored', 'Missing Razorpay order_id');
            return ['ok' => true, 'status' => 200, 'message' => 'Event ignored (no matching order ID).'];
        }

        $this->db->beginTransaction();
        try {
            $paymentRow = $this->payments->findByGatewayOrderId(PaymentRepository::GATEWAY_RAZORPAY, $rzpOrderId);
            if ($paymentRow === null) {
                $this->payments->updateWebhookEventStatus($webhookRowId, 'ignored', 'Order not found');
                $this->db->commit();
                return ['ok' => true, 'status' => 200, 'message' => 'No matching local payment record.'];
            }

            $order = $this->orders->lockByIdForUpdate((int) $paymentRow['order_id']);
            if ($order === null) {
                $this->payments->updateWebhookEventStatus($webhookRowId, 'ignored', 'Parent order missing');
                $this->db->commit();
                return ['ok' => true, 'status' => 200, 'message' => 'No matching local order.'];
            }

            $orderId = (int) $order['id'];
            $paymentId = (int) $paymentRow['id'];
            $currentPaymentStatus = (string) $order['payment_status'];

            // Guard against payment ID reuse across different orders
            if ($rzpPaymentId !== null && $rzpPaymentId !== '') {
                $existingPay = $this->payments->findByGatewayPaymentId(PaymentRepository::GATEWAY_RAZORPAY, $rzpPaymentId);
                if ($existingPay !== null && (int) $existingPay['order_id'] !== $orderId) {
                    $this->payments->updateWebhookEventStatus($webhookRowId, 'failed', 'Payment ID collision');
                    $this->db->commit();
                    return ['ok' => false, 'status' => 409, 'error' => 'Payment ID collision detected.'];
                }
            }

            // Never downgrade an already paid order
            if ($currentPaymentStatus !== 'paid') {
                if ($eventType === 'payment.captured' || $eventType === 'order.paid') {
                    $this->confirmPaidOrderLocked($order, $paymentId, $rzpPaymentId);
                } elseif ($eventType === 'payment.authorized') {
                    $this->payments->updatePaymentOutcome($paymentId, $rzpPaymentId, 'authorized', true);
                    if ($currentPaymentStatus !== 'authorized') {
                        $this->orders->updateStatuses($orderId, 'authorized', (string) $order['order_status']);
                    }
                } elseif ($eventType === 'payment.failed' && $currentPaymentStatus !== 'authorized') {
                    $this->payments->updatePaymentOutcome($paymentId, $rzpPaymentId, 'failed', true);
                    $this->orders->updateStatuses($orderId, 'failed', (string) $order['order_status']);
                }
            }

            $this->payments->updateWebhookEventStatus($webhookRowId, 'processed');
            $this->db->commit();

            return ['ok' => true, 'status' => 200, 'message' => 'Webhook processed.'];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->payments->updateWebhookEventStatus($webhookRowId, 'failed', 'db_error_' . $e->getCode());
            $this->logError('webhook', (string) $e->getCode());
            return ['ok' => false, 'status' => 500, 'error' => 'Webhook processing error.'];
        }
    }

    /**
     * Shared transactional finalization path for verified captured payments used by
     * both checkout callback verification and webhooks.
     *
     * @param array<string, mixed> $lockedOrder
     * @return array{order_status: string, reservation_outcome: string}
     */
    private function confirmPaidOrderLocked(array $lockedOrder, int $paymentId, ?string $rzpPaymentId): array
    {
        $orderId = (int) $lockedOrder['id'];
        $outcome = $this->reservationService->confirmForPaidOrder($orderId);

        $targetOrderStatus = $outcome === 'manual_resolution' ? 'manual_resolution' : 'confirmed';

        $this->payments->updatePaymentOutcome($paymentId, $rzpPaymentId, 'captured', true);
        $this->orders->updateStatuses($orderId, 'paid', $targetOrderStatus);
        $this->clearOwnerCart((int) $lockedOrder['user_id']);

        return [
            'order_status' => $targetOrderStatus,
            'reservation_outcome' => $outcome,
        ];
    }

    private function clearOwnerCart(int $userId): void
    {
        $cartId = $this->carts->findCartIdByUserId($userId);
        if ($cartId !== null) {
            $this->carts->clearUserCart($cartId);
        }
    }

    private function logError(string $context, string $code): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir) || !is_writable($logDir)) {
            return;
        }

        $line = sprintf("[%s] PAYMENT_ERROR (%s): %s\n", date('Y-m-d H:i:s'), $context, $code);
        @file_put_contents($logDir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
