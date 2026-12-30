<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use PDOException;
use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Repositories\CartRepository;
use TrailCart\Services\CartService;

class CartController extends Controller
{
    private ?CartService $cartService = null;

    public function index(): void
    {
        $cart = $this->cartService()->getCart();

        $this->view('cart/index', [
            'title' => 'Your Cart — TrailCart',
            'robotsMeta' => 'noindex, nofollow',
            'pageScripts' => ['/assets/js/cart.js'],
            'cart' => $cart,
        ]);
    }

    public function show(): void
    {
        try {
            $cart = $this->cartService()->getCart();
            $this->json([
                'ok' => true,
                'cart' => $cart->toArray(),
            ]);
        } catch (PDOException) {
            $this->json([
                'ok' => false,
                'error' => 'Unable to load your cart right now.',
            ], 500);
        }
    }

    public function addItem(): void
    {
        $payload = $this->parseRequestPayload();
        if ($payload === null) {
            $this->json([
                'ok' => false,
                'error' => 'Invalid JSON request body.',
            ], 400);
            return;
        }

        // Ignore any client-supplied price, name, subtotal, total, or stock fields.
        $variantId = $payload['variant_id'] ?? null;
        $quantity = $payload['quantity'] ?? 1;

        $result = $this->cartService()->addItem($variantId, $quantity);

        if (!$result['ok']) {
            $this->json([
                'ok' => false,
                'error' => $result['error'] ?? 'Unable to add item to cart.',
            ], $result['status']);
            return;
        }

        $addedItem = null;
        $addedVariantId = is_numeric($variantId) ? (int) $variantId : 0;
        $addedQty = is_numeric($quantity) ? max(1, (int) $quantity) : 1;

        foreach ($result['cart']->items as $item) {
            if ($item->variantId === $addedVariantId) {
                $addedItem = [
                    'item_id' => $item->sku,
                    'item_name' => $item->productName,
                    'item_category' => $item->category,
                    'item_variant' => $item->variantName,
                    'price' => round($item->unitPricePaise / 100, 2),
                    'quantity' => $addedQty,
                    'currency' => $result['cart']->currency,
                ];
                break;
            }
        }

        $this->json([
            'ok' => true,
            'message' => $result['message'] ?? 'Added to your cart.',
            'cart' => $result['cart']->toArray(),
            'added_item' => $addedItem,
        ], $result['status']);
    }

    public function updateItem(string $variantId): void
    {
        $payload = $this->parseRequestPayload();
        if ($payload === null) {
            $this->json([
                'ok' => false,
                'error' => 'Invalid JSON request body.',
            ], 400);
            return;
        }

        $quantity = $payload['quantity'] ?? null;

        $result = $this->cartService()->updateItemQuantity($variantId, $quantity);

        if (!$result['ok']) {
            $this->json([
                'ok' => false,
                'error' => $result['error'] ?? 'Unable to update cart item.',
            ], $result['status']);
            return;
        }

        $this->json([
            'ok' => true,
            'message' => $result['message'] ?? 'Quantity updated.',
            'cart' => $result['cart']->toArray(),
        ], $result['status']);
    }

    public function removeItem(string $variantId): void
    {
        $result = $this->cartService()->removeItem($variantId);

        if (!$result['ok']) {
            $this->json([
                'ok' => false,
                'error' => $result['error'] ?? 'Unable to remove cart item.',
            ], $result['status']);
            return;
        }

        $this->json([
            'ok' => true,
            'message' => $result['message'] ?? 'Item removed from cart.',
            'cart' => $result['cart']->toArray(),
        ], $result['status']);
    }

    public function clear(): void
    {
        try {
            $cart = $this->cartService()->clearCart();
            $this->json([
                'ok' => true,
                'message' => 'Your cart has been cleared.',
                'cart' => $cart->toArray(),
            ]);
        } catch (PDOException) {
            $this->json([
                'ok' => false,
                'error' => 'Unable to clear your cart right now.',
            ], 500);
        }
    }

    /**
     * Parses JSON body (preferred for Fetch API) or falls back to $_POST form fields.
     * Returns null when a JSON Content-Type header carries malformed JSON.
     *
     * @return array<string, mixed>|null
     */
    private function parseRequestPayload(): ?array
    {
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            if ($raw === false || trim($raw) === '') {
                return [];
            }

            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return null;
            }

            return $decoded;
        }

        return $_POST;
    }

    private function cartService(): CartService
    {
        if ($this->cartService === null) {
            $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
            $pdo = Database::connection($dbConfig);
            $this->cartService = new CartService(new CartRepository($pdo));
        }

        return $this->cartService;
    }
}
