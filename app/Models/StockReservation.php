<?php

declare(strict_types=1);

namespace TrailCart\Models;

class StockReservation
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_RELEASED = 'released';
    public const STATUS_EXPIRED = 'expired';

    public function __construct(
        public readonly int $id,
        public readonly int $orderId,
        public readonly int $variantId,
        public readonly int $quantity,
        public readonly string $status,
        public readonly string $reservedAt,
        public readonly string $expiresAt,
        public readonly ?string $releasedAt = null,
        public readonly ?string $confirmedAt = null,
        public readonly string $createdAt = '',
        public readonly string $updatedAt = ''
    ) {
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: (int) ($row['id'] ?? 0),
            orderId: (int) ($row['order_id'] ?? 0),
            variantId: (int) ($row['variant_id'] ?? 0),
            quantity: (int) ($row['quantity'] ?? 0),
            status: (string) ($row['status'] ?? self::STATUS_ACTIVE),
            reservedAt: (string) ($row['reserved_at'] ?? ''),
            expiresAt: (string) ($row['expires_at'] ?? ''),
            releasedAt: isset($row['released_at']) && $row['released_at'] !== null ? (string) $row['released_at'] : null,
            confirmedAt: isset($row['confirmed_at']) && $row['confirmed_at'] !== null ? (string) $row['confirmed_at'] : null,
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? '')
        );
    }
}
