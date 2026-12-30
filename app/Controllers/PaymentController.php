<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Repositories\CartRepository;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Repositories\PaymentRepository;
use TrailCart\Services\PaymentService;
use TrailCart\Services\RazorpayGateway;

class PaymentController extends Controller
{
    /**
     * Reuses or creates a Razorpay order for an existing unpaid order (retry payment flow).
     */
    public function createRazorpayOrder(string $orderNumber): void
    {
        $user = auth_user();
        if ($user === null) {
            $this->json(['ok' => false, 'error' => 'Authentication required.'], 401);
            return;
        }

        $pdo = $this->db();
        $orders = new OrderRepository($pdo);
        $order = $orders->findByOrderNumber(trim($orderNumber));

        if ($order === null) {
            $this->json(['ok' => false, 'error' => 'Order not found.'], 404);
            return;
        }

        $result = $this->paymentService()->createOrReuseRazorpayOrder((int) $order['id'], $user['id']);

        if (!$result['ok']) {
            $this->json(['ok' => false, 'error' => $result['error'] ?? 'Unable to initialize payment.'], $result['status']);
            return;
        }

        $this->json([
            'ok' => true,
            'order_number' => (string) $order['order_number'],
            'razorpay' => $result['data'],
            'prefill' => [
                'name' => (string) ($order['shipping_name'] ?? $user['name']),
                'email' => (string) $user['email'],
                'contact' => (string) ($order['shipping_phone'] ?? ''),
            ],
        ]);
    }

    /**
     * Server-side HMAC-SHA256 verification for Razorpay Checkout callback.
     */
    public function verify(): void
    {
        $user = auth_user();
        if ($user === null) {
            $this->json(['ok' => false, 'error' => 'Authentication required.'], 401);
            return;
        }

        $payload = $this->parsePayload();
        if ($payload === null) {
            $this->json(['ok' => false, 'error' => 'Invalid JSON request body.'], 400);
            return;
        }

        $orderNumber = (string) ($payload['order_number'] ?? '');
        $razorpayOrderId = (string) ($payload['razorpay_order_id'] ?? '');
        $razorpayPaymentId = (string) ($payload['razorpay_payment_id'] ?? '');
        $signature = (string) ($payload['razorpay_signature'] ?? '');

        $result = $this->paymentService()->verifyCheckoutCallback(
            $user['id'],
            $orderNumber,
            $razorpayOrderId,
            $razorpayPaymentId,
            $signature
        );

        if (!$result['ok']) {
            $this->json([
                'ok' => false,
                'payment_status' => $result['payment_status'] ?? null,
                'order_status' => $result['order_status'] ?? null,
                'error' => $result['error'] ?? 'Payment verification failed.',
            ], $result['status']);
            return;
        }

        $this->json([
            'ok' => true,
            'already_paid' => (bool) ($result['already_paid'] ?? false),
            'payment_status' => $result['payment_status'] ?? 'pending',
            'order_status' => $result['order_status'] ?? 'pending',
            'message' => $result['message'] ?? 'Payment verified.',
            'redirect_url' => '/orders/' . rawurlencode(trim($orderNumber)),
        ]);
    }

    /**
     * Records a client-reported Razorpay payment failure/cancellation safely.
     */
    public function markFailed(): void
    {
        $user = auth_user();
        if ($user === null) {
            $this->json(['ok' => false, 'error' => 'Authentication required.'], 401);
            return;
        }

        $payload = $this->parsePayload();
        if ($payload === null) {
            $this->json(['ok' => false, 'error' => 'Invalid JSON request body.'], 400);
            return;
        }

        $result = $this->paymentService()->recordPaymentFailure(
            $user['id'],
            (string) ($payload['order_number'] ?? ''),
            (string) ($payload['razorpay_order_id'] ?? '')
        );

        $this->json($result, $result['status']);
    }

    /**
     * Razorpay webhook endpoint. Uses X-Razorpay-Signature HMAC-SHA256 verification
     * against the exact raw request body — NOT browser CSRF middleware.
     */
    public function webhook(): void
    {
        $rawBody = file_get_contents('php://input');
        $rawBody = $rawBody === false ? '' : $rawBody;
        $signature = (string) ($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');
        $eventId = isset($_SERVER['HTTP_X_RAZORPAY_EVENT_ID']) ? (string) $_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] : null;

        $result = $this->paymentService()->handleWebhook($rawBody, $signature, $eventId);

        $this->json($result, $result['status']);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parsePayload(): ?array
    {
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            if ($raw === false || trim($raw) === '') {
                return [];
            }

            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : null;
        }

        return $_POST;
    }

    private function db(): \PDO
    {
        $config = require dirname(__DIR__, 2) . '/config/database.php';
        return Database::connection($config);
    }

    private function paymentService(): PaymentService
    {
        $pdo = $this->db();
        $rzpConfig = require dirname(__DIR__, 2) . '/config/razorpay.php';

        return new PaymentService(
            $pdo,
            new OrderRepository($pdo),
            new PaymentRepository($pdo),
            new CartRepository($pdo),
            new RazorpayGateway($rzpConfig)
        );
    }
}
