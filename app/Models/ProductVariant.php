<?php

declare(strict_types=1);

namespace TrailCart\Models;

class ProductVariant
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public readonly int $id,
        public readonly int $productId,
        public readonly string $sku,
        public readonly string $variantName,
        public readonly array $attributes,
        public readonly string $price,
        public readonly int $stockQuantity,
        public readonly int $reservedQuantity,
        public readonly bool $isActive
    ) {
    }

    public function availableStock(): int
    {
        return max(0, $this->stockQuantity - $this->reservedQuantity);
    }

    public function isInStock(): bool
    {
        return $this->isActive && $this->availableStock() > 0;
    }

    public function formattedPrice(): string
    {
        return '₹' . number_format((float) $this->price, 2);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $rawAttributes = $row['attributes'] ?? '{}';
        $decoded = is_string($rawAttributes)
            ? json_decode($rawAttributes, true)
            : (is_array($rawAttributes) ? $rawAttributes : []);

        return new self(
            id: (int) ($row['id'] ?? 0),
            productId: (int) ($row['product_id'] ?? 0),
            sku: (string) ($row['sku'] ?? ''),
            variantName: (string) ($row['variant_name'] ?? ''),
            attributes: is_array($decoded) ? $decoded : [],
            price: number_format((float) ($row['price'] ?? 0), 2, '.', ''),
            stockQuantity: (int) ($row['stock_quantity'] ?? 0),
            reservedQuantity: (int) ($row['reserved_quantity'] ?? 0),
            isActive: (int) ($row['is_active'] ?? 0) === 1
        );
    }
}
