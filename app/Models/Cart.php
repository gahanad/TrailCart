<?php

declare(strict_types=1);

namespace TrailCart\Models;

class Cart
{
    /**
     * @param list<CartItem> $items
     * @param list<string> $warnings
     */
    public function __construct(
        public readonly array $items = [],
        public readonly int $itemCount = 0,
        public readonly int $distinctCount = 0,
        public readonly int $subtotalPaise = 0,
        public readonly int $totalPaise = 0,
        public readonly string $currency = 'INR',
        public readonly bool $hasIssues = false,
        public readonly array $warnings = []
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function subtotal(): string
    {
        return CartItem::formatDecimal($this->subtotalPaise);
    }

    public function subtotalFormatted(): string
    {
        return CartItem::formatInr($this->subtotalPaise);
    }

    public function total(): string
    {
        return CartItem::formatDecimal($this->totalPaise);
    }

    public function totalFormatted(): string
    {
        return CartItem::formatInr($this->totalPaise);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'item_count' => $this->itemCount,
            'distinct_count' => $this->distinctCount,
            'subtotal' => $this->subtotal(),
            'subtotal_formatted' => $this->subtotalFormatted(),
            'total' => $this->total(),
            'total_formatted' => $this->totalFormatted(),
            'has_issues' => $this->hasIssues,
            'warnings' => $this->warnings,
            'items' => array_map(
                static fn (CartItem $item): array => $item->toArray(),
                $this->items
            ),
        ];
    }
}
