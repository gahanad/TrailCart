<?php

declare(strict_types=1);

namespace TrailCart\Models;

class CartItem
{
    public function __construct(
        public readonly int $variantId,
        public readonly int $productId,
        public readonly string $productName,
        public readonly string $productSlug,
        public readonly string $category,
        public readonly string $variantName,
        public readonly string $sku,
        public readonly string $imageUrl,
        public readonly int $quantity,
        public readonly int $unitPricePaise,
        public readonly int $lineTotalPaise,
        public readonly int $availableStock,
        public readonly bool $isAvailable,
        public readonly ?string $stockIssue = null
    ) {
    }

    public function unitPrice(): string
    {
        return self::formatDecimal($this->unitPricePaise);
    }

    public function unitPriceFormatted(): string
    {
        return self::formatInr($this->unitPricePaise);
    }

    public function lineTotal(): string
    {
        return self::formatDecimal($this->lineTotalPaise);
    }

    public function lineTotalFormatted(): string
    {
        return self::formatInr($this->lineTotalPaise);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'variant_id' => $this->variantId,
            'product_id' => $this->productId,
            'product_name' => $this->productName,
            'product_slug' => $this->productSlug,
            'category' => $this->category,
            'variant_name' => $this->variantName,
            'sku' => $this->sku,
            'image_url' => $this->imageUrl,
            'quantity' => $this->quantity,
            'unit_price' => $this->unitPrice(),
            'unit_price_formatted' => $this->unitPriceFormatted(),
            'line_total' => $this->lineTotal(),
            'line_total_formatted' => $this->lineTotalFormatted(),
            'available_stock' => $this->availableStock,
            'is_available' => $this->isAvailable,
            'stock_issue' => $this->stockIssue,
        ];
    }

    public static function formatDecimal(int $paise): string
    {
        $abs = abs($paise);
        $sign = $paise < 0 ? '-' : '';

        return $sign . sprintf('%d.%02d', intdiv($abs, 100), $abs % 100);
    }

    public static function formatInr(int $paise): string
    {
        $abs = abs($paise);
        $sign = $paise < 0 ? '-' : '';
        $rupees = number_format(intdiv($abs, 100));
        $sub = sprintf('%02d', $abs % 100);

        return $sign . '₹' . $rupees . '.' . $sub;
    }
}
