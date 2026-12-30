<?php

declare(strict_types=1);

namespace TrailCart\Models;

class Product
{
    /**
     * @param list<ProductVariant> $variants
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly string $description,
        public readonly string $category,
        public readonly string $basePrice,
        public readonly ?string $image,
        public readonly bool $isActive,
        public readonly string $createdAt = '',
        public readonly string $updatedAt = '',
        public readonly ?string $startingPrice = null,
        public readonly int $totalAvailableStock = 0,
        public readonly int $variantCount = 0,
        public readonly array $variants = []
    ) {
    }

    public function displayPrice(): string
    {
        $price = $this->startingPrice ?? $this->basePrice;

        return '₹' . number_format((float) $price, 2);
    }

    public function shortDescription(int $maxLength = 110): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $this->description) ?? '');

        if (mb_strlen($clean, 'UTF-8') <= $maxLength) {
            return $clean;
        }

        return rtrim(mb_substr($clean, 0, $maxLength - 1, 'UTF-8')) . '…';
    }

    public function imageUrl(): string
    {
        if ($this->image !== null && $this->image !== '') {
            return $this->image;
        }

        return match ($this->slug) {
            'trekking-backpack' => '/assets/images/trekking-backpack.svg',
            'portable-camping-lantern' => '/assets/images/portable-camping-lantern.svg',
            'insulated-travel-bottle' => '/assets/images/insulated-travel-bottle.svg',
            default => '/assets/images/product-placeholder.svg',
        };
    }

    public function isInStock(): bool
    {
        return $this->totalAvailableStock > 0;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<ProductVariant> $variants
     */
    public static function fromArray(array $row, array $variants = []): self
    {
        $startingPrice = isset($row['starting_price']) && $row['starting_price'] !== null
            ? number_format((float) $row['starting_price'], 2, '.', '')
            : null;

        return new self(
            id: (int) ($row['id'] ?? 0),
            name: (string) ($row['name'] ?? ''),
            slug: (string) ($row['slug'] ?? ''),
            description: (string) ($row['description'] ?? ''),
            category: (string) ($row['category'] ?? ''),
            basePrice: number_format((float) ($row['base_price'] ?? 0), 2, '.', ''),
            image: isset($row['image']) && $row['image'] !== '' ? (string) $row['image'] : null,
            isActive: (int) ($row['is_active'] ?? 0) === 1,
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
            startingPrice: $startingPrice,
            totalAvailableStock: (int) ($row['total_available_stock'] ?? 0),
            variantCount: (int) ($row['variant_count'] ?? count($variants)),
            variants: $variants
        );
    }
}
