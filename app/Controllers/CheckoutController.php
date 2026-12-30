<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Core\Session;
use TrailCart\Repositories\CartRepository;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Repositories\PaymentRepository;
use TrailCart\Services\AnalyticsService;
use TrailCart\Services\CartService;
use TrailCart\Services\OrderService;
use TrailCart\Services\PaymentService;
use TrailCart\Services\RazorpayGateway;

class CheckoutController extends Controller
{
    public function index(): void
    {
        $cartService = $this->cartService();
        $cart = $cartService->getCart();
        $user = auth_user();
        $gateway = $this->razorpayGateway();
        $analytics = AnalyticsService::fromConfig();

        $ga4Events = [];
        if ($analytics->isEnabled() && !$cart->isEmpty()) {
            $ga4Events[] = $analytics->buildBeginCheckoutEvent($cart);
        }

        $this->view('checkout/index', [
            'title' => 'Checkout — TrailCart',
            'robotsMeta' => 'noindex, nofollow',
            'ga4Events' => $ga4Events,
            'pageScripts' => ['/assets/js/checkout.js'],
            'cart' => $cart,
            'gatewayConfigured' => $gateway->isConfigured(),
            'errors' => [],
            'old' => [
                'shipping_name' => $user['name'] ?? '',
                'shipping_phone' => '',
                'shipping_address_line' => '',
                'shipping_city' => '',
                'shipping_state' => '',
                'shipping_postal_code' => '',
            ],
        ]);
    }

    /**
     * Creates a pending TrailCart order and initializes/reuses a Razorpay order.
     */
    public function placeOrder(): void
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

        $orderService = $this->orderService();
        $orderResult = $orderService->createPendingOrderFromCart($user['id'], $payload);

        if (!$orderResult['ok']) {
            $this->json([
                'ok' => false,
                'error' => $orderResult['error'] ?? 'Unable to create order.',
                'errors' => $orderResult['errors'] ?? [],
            ], $orderResult['status']);
            return;
        }

        $order = $orderResult['order'];
        $paymentResult = $this->paymentService()->createOrReuseRazorpayOrder((int) $order['id'], $user['id']);

        if (!$paymentResult['ok']) {
            $this->json([
                'ok' => false,
                'order_number' => (string) $order['order_number'],
                'redirect_url' => '/orders/' . rawurlencode((string) $order['order_number']),
                'error' => $paymentResult['error'] ?? 'Order created, but Razorpay payment could not be initialized.',
            ], $paymentResult['status']);
            return;
        }

        $this->json([
            'ok' => true,
            'order_number' => (string) $order['order_number'],
            'redirect_url' => '/orders/' . rawurlencode((string) $order['order_number']),
            'razorpay' => $paymentResult['data'],
            'prefill' => [
                'name' => (string) ($order['shipping_name'] ?? $user['name']),
                'email' => (string) $user['email'],
                'contact' => (string) ($order['shipping_phone'] ?? ''),
            ],
        ], 201);
    }

    public function showOrder(string $orderNumber): void
    {
        $user = auth_user();
        if ($user === null) {
            Session::flash('error', 'Please sign in to view your order.');
            $this->redirect('/login');
            return;
        }

        $result = $this->orderService()->getOrderForViewer($orderNumber, $user['id'], is_admin());

        if (!$result['ok']) {
            $this->view('orders/show', [
                'title' => 'Order Unavailable — TrailCart',
                'robotsMeta' => 'noindex, nofollow',
                'pageScripts' => [],
                'order' => null,
                'items' => [],
                'payment' => null,
                'gatewayConfigured' => false,
                'errorStatus' => $result['status'],
                'errorMessage' => $result['error'] ?? 'Order not found.',
            ], $result['status']);
            return;
        }

        $order = $result['order'];
        $items = $result['items'] ?? [];
        $analytics = AnalyticsService::fromConfig();
        $ga4Events = [];

        // Emit GA4 purchase event ONLY when:
        // 1. GA4 is configured (avoid suppressing future tracking while disabled)
        // 2. Order payment_status is verified 'paid'
        // 3. Viewing user owns the order (admin views do not consume customer event)
        // 4. Atomic DB claim succeeds (rowCount === 1 prevents refreshes & concurrent duplicates)
        if (
            $analytics->isEnabled()
            && ($order['payment_status'] ?? '') === 'paid'
            && (int) ($order['user_id'] ?? 0) === $user['id']
        ) {
            $orderRepo = new OrderRepository($this->db());
            if ($orderRepo->claimPurchaseAnalyticsEvent((int) $order['id'], $user['id'])) {
                $ga4Events[] = $analytics->buildPurchaseEvent($order, $items);
            }
        }

        $this->view('orders/show', [
            'title' => 'Order ' . ($order['order_number'] ?? '') . ' — TrailCart',
            'robotsMeta' => 'noindex, nofollow',
            'ga4Events' => $ga4Events,
            'pageScripts' => ['/assets/js/checkout.js'],
            'order' => $order,
            'items' => $items,
            'payment' => $result['payment'] ?? null,
            'gatewayConfigured' => $this->razorpayGateway()->isConfigured(),
            'errorStatus' => null,
            'errorMessage' => null,
        ]);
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

    private function cartService(): CartService
    {
        return new CartService(new CartRepository($this->db()));
    }

    private function orderService(): OrderService
    {
        $pdo = $this->db();
        return new OrderService($pdo, new OrderRepository($pdo), new PaymentRepository($pdo), $this->cartService());
    }

    private function razorpayGateway(): RazorpayGateway
    {
        $config = require dirname(__DIR__, 2) . '/config/razorpay.php';
        return new RazorpayGateway($config);
    }

    private function paymentService(): PaymentService
    {
        $pdo = $this->db();
        return new PaymentService(
            $pdo,
            new OrderRepository($pdo),
            new PaymentRepository($pdo),
            new CartRepository($pdo),
            $this->razorpayGateway()
        );
    }
}
