<?php

declare(strict_types=1);

namespace TrailCart\Services;

use TrailCart\Models\Cart;
use TrailCart\Models\Product;
use TrailCart\Models\ProductVariant;

/**
 * Builds GA4 ecommerce event payloads using authoritative server-side data.
 *
 * Floating-point numbers produced here are strictly for outbound GA4 display
 * telemetry and are NEVER used for cart, order, or payment calculations.
 */
class AnalyticsService
{
    private const CURRENCY = 'INR';

    private readonly string $measurementId;
    private readonly bool $enabled;

    /**
     * @param array{ga4_measurement_id?: string, enabled?: bool} $config
     */
    public function __construct(array $config = [])
    {
        $rawId = isset($config['ga4_measurement_id']) ? strtoupper(trim((string) $config['ga4_measurement_id'])) : '';
        $valid = $rawId !== '' && preg_match('/^G-[A-Z0-9]{4,20}$/', $rawId) === 1;

        $this->measurementId = $valid ? $rawId : '';
        $this->enabled = $valid && ($config['enabled'] ?? true) === true;
    }

    public static function fromConfig(): self
    {
        /** @var array{ga4_measurement_id?: string, enabled?: bool} $config */
        $config = require dirname(__DIR__, 2) . '/config/analytics.php';

        return new self($config);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function measurementId(): string
    {
        return $this->measurementId;
    }

    /**
     * @return array{event: string, params: array<string, mixed>}
     */
    public function buildViewItemEvent(Product $product, ?ProductVariant $variant = null): array
    {
        $activeVariant = $variant ?? ($product->variants[0] ?? null);

        $itemId = $activeVariant !== null ? $activeVariant->sku : (string) $product->id;
        $price = $activeVariant !== null
            ? self::decimalToNumber($activeVariant->price)
            : self::decimalToNumber($product->startingPrice ?? $product->basePrice);

        $item = [
            'item_id' => $itemId,
            'item_name' => $product->name,
            'item_category' => $product->category,
            'price' => $price,
            'quantity' => 1,
        ];

        if ($activeVariant !== null && $activeVariant->variantName !== '') {
            $item['item_variant'] = $activeVariant->variantName;
        }

        return [
            'event' => 'view_item',
            'params' => [
                'currency' => self::CURRENCY,
                'value' => $price,
                'items' => [$item],
            ],
        ];
    }

    /**
     * @return array{event: string, params: array<string, mixed>}
     */
    public function buildBeginCheckoutEvent(Cart $cart): array
    {
        $items = [];
        foreach ($cart->items as $item) {
            $entry = [
                'item_id' => $item->sku,
                'item_name' => $item->productName,
                'price' => self::paiseToNumber($item->unitPricePaise),
                'quantity' => $item->quantity,
            ];
            if ($item->category !== '') {
                $entry['item_category'] = $item->category;
            }
            if ($item->variantName !== '') {
                $entry['item_variant'] = $item->variantName;
            }
            $items[] = $entry;
        }

        return [
            'event' => 'begin_checkout',
            'params' => [
                'currency' => self::CURRENCY,
                'value' => self::paiseToNumber($cart->totalPaise),
                'items' => $items,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $order
     * @param list<array<string, mixed>> $orderItems
     * @return array{event: string, params: array<string, mixed>}
     */
    public function buildPurchaseEvent(array $order, array $orderItems): array
    {
        $items = [];
        foreach ($orderItems as $row) {
            $entry = [
                'item_id' => (string) ($row['sku'] ?? ''),
                'item_name' => (string) ($row['product_name'] ?? ''),
                'price' => self::decimalToNumber((string) ($row['unit_price'] ?? '0.00')),
                'quantity' => (int) ($row['quantity'] ?? 1),
            ];
            if (!empty($row['variant_name'])) {
                $entry['item_variant'] = (string) $row['variant_name'];
            }
            $items[] = $entry;
        }

        return [
            'event' => 'purchase',
            'params' => [
                'transaction_id' => (string) ($order['order_number'] ?? ''),
                'currency' => (string) ($order['currency'] ?? self::CURRENCY),
                'value' => self::decimalToNumber((string) ($order['total_amount'] ?? '0.00')),
                'items' => $items,
            ],
        ];
    }

    public static function paiseToNumber(int $paise): float
    {
        return round($paise / 100, 2);
    }

    public static function decimalToNumber(string $decimal): float
    {
        return round(CartService::decimalToPaise($decimal) / 100, 2);
    }

    /**
     * Encodes an event payload safely for embedding inside a <script type="application/json"> tag.
     *
     * @param array<string, mixed> $payload
     */
    public static function encodeJson(array $payload): string
    {
        $json = json_encode(
            $payload,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        return $json !== false ? $json : '{}';
    }
}
