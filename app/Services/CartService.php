<?php

declare(strict_types=1);

namespace TrailCart\Services;

use PDOException;
use TrailCart\Core\Session;
use TrailCart\Models\Cart;
use TrailCart\Models\CartItem;
use TrailCart\Models\Product;
use TrailCart\Repositories\CartRepository;

class CartService
{
    public const MAX_ITEM_QUANTITY = 99;
    private const GUEST_CART_KEY = 'guest_cart';

    public function __construct(private readonly CartRepository $repository)
    {
    }

    public function getCart(): Cart
    {
        $quantities = $this->readCurrentQuantities();

        if ($quantities === []) {
            return new Cart();
        }

        $rowsById = $this->repository->getVariantsWithProductsByIds(array_keys($quantities));
        $items = [];
        $warnings = [];
        $itemCount = 0;
        $subtotalPaise = 0;
        $hasIssues = false;

        foreach ($quantities as $variantId => $qty) {
            $row = $rowsById[$variantId] ?? null;

            if ($row === null) {
                $hasIssues = true;
                $warnings[] = 'An item in your cart is no longer available and should be removed.';
                $items[] = new CartItem(
                    variantId: $variantId,
                    productId: 0,
                    productName: 'Unavailable Product',
                    productSlug: '',
                    category: '',
                    variantName: 'Removed Variant',
                    sku: 'N/A',
                    imageUrl: '/assets/images/product-placeholder.svg',
                    quantity: $qty,
                    unitPricePaise: 0,
                    lineTotalPaise: 0,
                    availableStock: 0,
                    isAvailable: false,
                    stockIssue: 'missing_variant'
                );
                $itemCount += $qty;
                continue;
            }

            $productActive = (int) $row['product_is_active'] === 1;
            $variantActive = (int) $row['variant_is_active'] === 1;
            $availableStock = max(0, (int) $row['stock_quantity'] - (int) $row['reserved_quantity']);
            $unitPricePaise = self::decimalToPaise((string) $row['price']);
            $lineTotalPaise = $unitPricePaise * $qty;

            $stockIssue = null;
            $isAvailable = true;

            if (!$productActive) {
                $isAvailable = false;
                $stockIssue = 'inactive_product';
                $hasIssues = true;
                $warnings[] = "{$row['product_name']} is no longer available.";
            } elseif (!$variantActive) {
                $isAvailable = false;
                $stockIssue = 'inactive_variant';
                $hasIssues = true;
                $warnings[] = "{$row['product_name']} ({$row['variant_name']}) is no longer available.";
            } elseif ($availableStock <= 0) {
                $isAvailable = false;
                $stockIssue = 'out_of_stock';
                $hasIssues = true;
                $warnings[] = "{$row['product_name']} ({$row['variant_name']}) is currently out of stock.";
            } elseif ($qty > $availableStock) {
                $stockIssue = 'insufficient_stock';
                $hasIssues = true;
                $warnings[] = "Only {$availableStock} unit(s) of {$row['product_name']} ({$row['variant_name']}) are currently available.";
            }

            $image = isset($row['image']) && is_string($row['image']) && $row['image'] !== ''
                ? $row['image']
                : Product::fromArray([
                    'slug' => (string) $row['product_slug'],
                    'image' => null,
                ])->imageUrl();

            $items[] = new CartItem(
                variantId: $variantId,
                productId: (int) $row['product_id'],
                productName: (string) $row['product_name'],
                productSlug: (string) $row['product_slug'],
                category: (string) $row['category'],
                variantName: (string) $row['variant_name'],
                sku: (string) $row['sku'],
                imageUrl: $image,
                quantity: $qty,
                unitPricePaise: $unitPricePaise,
                lineTotalPaise: $lineTotalPaise,
                availableStock: $availableStock,
                isAvailable: $isAvailable,
                stockIssue: $stockIssue
            );

            $itemCount += $qty;
            if ($isAvailable) {
                $subtotalPaise += $lineTotalPaise;
            }
        }

        return new Cart(
            items: $items,
            itemCount: $itemCount,
            distinctCount: count($items),
            subtotalPaise: $subtotalPaise,
            totalPaise: $subtotalPaise,
            currency: 'INR',
            hasIssues: $hasIssues,
            warnings: array_values(array_unique($warnings))
        );
    }

    public function getCartItemCount(): int
    {
        $userId = $this->currentUserId();

        if ($userId !== null) {
            return $this->repository->getUserCartItemCount($userId);
        }

        return array_sum($this->readGuestQuantities());
    }

    /**
     * @return array{ok: bool, status: int, message?: string, error?: string, cart?: Cart}
     */
    public function addItem(mixed $variantIdRaw, mixed $quantityRaw): array
    {
        $variantId = $this->parsePositiveInt($variantIdRaw);
        if ($variantId === null) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Please select a valid product variant.',
            ];
        }

        $quantity = $this->parsePositiveInt($quantityRaw);
        if ($quantity === null) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Quantity must be a positive whole number.',
            ];
        }

        if ($quantity > self::MAX_ITEM_QUANTITY) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Maximum quantity per item is ' . self::MAX_ITEM_QUANTITY . '.',
            ];
        }

        try {
            $row = $this->repository->getVariantWithProductById($variantId);

            if ($row === null) {
                return [
                    'ok' => false,
                    'status' => 404,
                    'error' => 'Product variant not found.',
                ];
            }

            if ((int) $row['product_is_active'] !== 1) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'error' => 'This product is no longer available.',
                ];
            }

            if ((int) $row['variant_is_active'] !== 1) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'error' => 'The selected variant is no longer available.',
                ];
            }

            $availableStock = max(0, (int) $row['stock_quantity'] - (int) $row['reserved_quantity']);
            if ($availableStock <= 0) {
                return [
                    'ok' => false,
                    'status' => 409,
                    'error' => 'This variant is currently out of stock.',
                ];
            }

            $currentQuantities = $this->readCurrentQuantities();
            $existingQuantity = $currentQuantities[$variantId] ?? 0;
            $newQuantity = $existingQuantity + $quantity;

            if ($newQuantity > self::MAX_ITEM_QUANTITY) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'error' => 'Cannot exceed ' . self::MAX_ITEM_QUANTITY . ' units of a single variant.',
                ];
            }

            if ($newQuantity > $availableStock) {
                return [
                    'ok' => false,
                    'status' => 409,
                    'error' => "Only {$availableStock} unit(s) are currently available in stock.",
                ];
            }

            $this->persistQuantity($variantId, $newQuantity);

            return [
                'ok' => true,
                'status' => 200,
                'message' => $existingQuantity > 0 ? 'Cart quantity updated.' : 'Added to your cart.',
                'cart' => $this->getCart(),
            ];
        } catch (PDOException $e) {
            $this->logDatabaseError('add_item', $e);

            return [
                'ok' => false,
                'status' => 500,
                'error' => 'Unable to update your cart right now. Please try again.',
            ];
        }
    }

    /**
     * @return array{ok: bool, status: int, message?: string, error?: string, cart?: Cart}
     */
    public function updateItemQuantity(mixed $variantIdRaw, mixed $quantityRaw): array
    {
        $variantId = $this->parsePositiveInt($variantIdRaw);
        if ($variantId === null) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Invalid product variant.',
            ];
        }

        $quantity = $this->parsePositiveInt($quantityRaw);
        if ($quantity === null) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Quantity must be a positive whole number.',
            ];
        }

        if ($quantity > self::MAX_ITEM_QUANTITY) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Maximum quantity per item is ' . self::MAX_ITEM_QUANTITY . '.',
            ];
        }

        try {
            $currentQuantities = $this->readCurrentQuantities();
            if (!array_key_exists($variantId, $currentQuantities)) {
                return [
                    'ok' => false,
                    'status' => 404,
                    'error' => 'Item not found in your cart.',
                ];
            }

            $row = $this->repository->getVariantWithProductById($variantId);
            if ($row === null || (int) $row['product_is_active'] !== 1 || (int) $row['variant_is_active'] !== 1) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'error' => 'This item is no longer available. Please remove it from your cart.',
                ];
            }

            $availableStock = max(0, (int) $row['stock_quantity'] - (int) $row['reserved_quantity']);
            if ($availableStock <= 0) {
                return [
                    'ok' => false,
                    'status' => 409,
                    'error' => 'This item is currently out of stock.',
                ];
            }

            if ($quantity > $availableStock) {
                return [
                    'ok' => false,
                    'status' => 409,
                    'error' => "Only {$availableStock} unit(s) are currently available in stock.",
                ];
            }

            $this->persistQuantity($variantId, $quantity);

            return [
                'ok' => true,
                'status' => 200,
                'message' => 'Quantity updated.',
                'cart' => $this->getCart(),
            ];
        } catch (PDOException $e) {
            $this->logDatabaseError('update_item', $e);

            return [
                'ok' => false,
                'status' => 500,
                'error' => 'Unable to update item quantity right now.',
            ];
        }
    }

    /**
     * @return array{ok: bool, status: int, message?: string, error?: string, cart?: Cart}
     */
    public function removeItem(mixed $variantIdRaw): array
    {
        $variantId = $this->parsePositiveInt($variantIdRaw);
        if ($variantId === null) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Invalid product variant.',
            ];
        }

        try {
            $userId = $this->currentUserId();

            if ($userId !== null) {
                $cartId = $this->repository->findCartIdByUserId($userId);
                if ($cartId === null || !$this->repository->removeUserItem($cartId, $variantId)) {
                    return [
                        'ok' => false,
                        'status' => 404,
                        'error' => 'Item not found in your cart.',
                    ];
                }
            } else {
                $guest = $this->readGuestQuantities();
                if (!array_key_exists($variantId, $guest)) {
                    return [
                        'ok' => false,
                        'status' => 404,
                        'error' => 'Item not found in your cart.',
                    ];
                }
                unset($guest[$variantId]);
                Session::set(self::GUEST_CART_KEY, $guest);
            }

            return [
                'ok' => true,
                'status' => 200,
                'message' => 'Item removed from cart.',
                'cart' => $this->getCart(),
            ];
        } catch (PDOException $e) {
            $this->logDatabaseError('remove_item', $e);

            return [
                'ok' => false,
                'status' => 500,
                'error' => 'Unable to remove item right now.',
            ];
        }
    }

    public function clearCart(): Cart
    {
        $userId = $this->currentUserId();

        if ($userId !== null) {
            $cartId = $this->repository->findCartIdByUserId($userId);
            if ($cartId !== null) {
                $this->repository->clearUserCart($cartId);
            }
        } else {
            Session::remove(self::GUEST_CART_KEY);
        }

        return new Cart();
    }

    /**
     * Merges any guest session cart items into the authenticated user's DB cart after login.
     */
    public function mergeGuestCartIntoUser(int $userId): void
    {
        $guestQuantities = $this->readGuestQuantities();
        if ($guestQuantities === [] || $userId <= 0) {
            return;
        }

        try {
            $rowsById = $this->repository->getVariantsWithProductsByIds(array_keys($guestQuantities));
            $userQuantities = $this->repository->getUserCartQuantities($userId);
            $cartId = $this->repository->findOrCreateCartId($userId);

            foreach ($guestQuantities as $variantId => $guestQty) {
                $row = $rowsById[$variantId] ?? null;
                if ($row === null || (int) $row['product_is_active'] !== 1 || (int) $row['variant_is_active'] !== 1) {
                    continue;
                }

                $available = max(0, (int) $row['stock_quantity'] - (int) $row['reserved_quantity']);
                if ($available <= 0) {
                    continue;
                }

                $mergedQty = min(
                    self::MAX_ITEM_QUANTITY,
                    $available,
                    ($userQuantities[$variantId] ?? 0) + $guestQty
                );

                if ($mergedQty > 0) {
                    $this->repository->setUserItemQuantity($cartId, $variantId, $mergedQty);
                }
            }

            Session::remove(self::GUEST_CART_KEY);
        } catch (PDOException $e) {
            $this->logDatabaseError('merge_guest_cart', $e);
        }
    }

    /**
     * Exact DECIMAL(10,2) string -> integer minor units (paise), avoiding float precision bugs.
     */
    public static function decimalToPaise(string $decimal): int
    {
        $trimmed = trim($decimal);
        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $trimmed, $matches) !== 1) {
            return 0;
        }

        $rupees = (int) $matches[1];
        $fraction = str_pad($matches[2] ?? '', 2, '0', STR_PAD_RIGHT);

        return ($rupees * 100) + (int) $fraction;
    }

    /**
     * @return array<int, int>
     */
    private function readCurrentQuantities(): array
    {
        $userId = $this->currentUserId();

        if ($userId !== null) {
            return $this->repository->getUserCartQuantities($userId);
        }

        return $this->readGuestQuantities();
    }

    /**
     * @return array<int, int>
     */
    private function readGuestQuantities(): array
    {
        $raw = Session::get(self::GUEST_CART_KEY, []);
        if (!is_array($raw)) {
            return [];
        }

        $clean = [];
        foreach ($raw as $variantId => $qty) {
            $vId = $this->parsePositiveInt($variantId);
            $q = $this->parsePositiveInt($qty);
            if ($vId !== null && $q !== null) {
                $clean[$vId] = min($q, self::MAX_ITEM_QUANTITY);
            }
        }

        return $clean;
    }

    private function persistQuantity(int $variantId, int $quantity): void
    {
        $userId = $this->currentUserId();

        if ($userId !== null) {
            $cartId = $this->repository->findOrCreateCartId($userId);
            $this->repository->setUserItemQuantity($cartId, $variantId, $quantity);
            return;
        }

        $guest = $this->readGuestQuantities();
        $guest[$variantId] = $quantity;
        Session::set(self::GUEST_CART_KEY, $guest);
    }

    private function currentUserId(): ?int
    {
        $user = auth_user();

        return $user !== null ? (int) $user['id'] : null;
    }

    private function parsePositiveInt(mixed $value): ?int
    {
        if (is_bool($value) || is_float($value) || is_array($value) || is_object($value)) {
            return null;
        }

        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || !ctype_digit($trimmed)) {
                return null;
            }

            $parsed = (int) $trimmed;

            return $parsed > 0 ? $parsed : null;
        }

        return null;
    }

    private function logDatabaseError(string $context, PDOException $exception): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir) || !is_writable($logDir)) {
            return;
        }

        $line = sprintf(
            "[%s] CART_DB_ERROR (%s): %s\n",
            date('Y-m-d H:i:s'),
            $context,
            $exception->getCode()
        );
        @file_put_contents($logDir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
