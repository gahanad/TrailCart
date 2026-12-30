<?php

declare(strict_types=1);

namespace TrailCart\Repositories;

use PDO;
use TrailCart\Models\StockReservation;

class StockReservationRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Locks product_variants rows in strict ascending ID order to prevent deadlocks.
     *
     * @param list<int> $variantIds
     * @return array<int, array<string, mixed>>
     */
    public function lockVariantsForUpdate(array $variantIds): array
    {
        $ids = array_values(array_unique(array_filter(
            $variantIds,
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            return [];
        }

        sort($ids, SORT_NUMERIC);

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT v.id,
                    v.product_id,
                    v.sku,
                    v.variant_name,
                    v.price,
                    v.stock_quantity,
                    v.reserved_quantity,
                    v.is_active AS variant_is_active,
                    p.name AS product_name,
                    p.is_active AS product_is_active
             FROM product_variants v
             INNER JOIN products p ON p.id = v.product_id
             WHERE v.id IN ({$placeholders})
             ORDER BY v.id ASC
             FOR UPDATE"
        );
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['id']] = $row;
        }

        return $map;
    }

    public function incrementReserved(int $variantId, int $quantity): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE product_variants
             SET reserved_quantity = reserved_quantity + :qty
             WHERE id = :id
               AND (stock_quantity - reserved_quantity) >= :check_qty
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $variantId,
            'qty' => $quantity,
            'check_qty' => $quantity,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function decrementReservedOnly(int $variantId, int $quantity): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE product_variants
             SET reserved_quantity = reserved_quantity - :qty
             WHERE id = :id
               AND reserved_quantity >= :check_qty
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $variantId,
            'qty' => $quantity,
            'check_qty' => $quantity,
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Permanently deducts physical stock and releases the matching active reservation hold.
     */
    public function confirmStockDeduction(int $variantId, int $quantity): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE product_variants
             SET stock_quantity = stock_quantity - :qty_stock,
                 reserved_quantity = reserved_quantity - :qty_res
             WHERE id = :id
               AND stock_quantity >= :check_stock
               AND reserved_quantity >= :check_res
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $variantId,
            'qty_stock' => $quantity,
            'qty_res' => $quantity,
            'check_stock' => $quantity,
            'check_res' => $quantity,
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Re-acquires and deducts physical stock for a late payment after reservation expiry.
     * Enforces available stock (stock_quantity - reserved_quantity) >= quantity so active
     * holds belonging to other customers are never stolen.
     */
    public function deductAvailablePhysicalStock(int $variantId, int $quantity): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE product_variants
             SET stock_quantity = stock_quantity - :qty
             WHERE id = :id
               AND (stock_quantity - reserved_quantity) >= :check_qty
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $variantId,
            'qty' => $quantity,
            'check_qty' => $quantity,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function create(int $orderId, int $variantId, int $quantity, int $ttlMinutes): int
    {
        $safeTtl = max(1, min(1440, $ttlMinutes));
        $stmt = $this->db->prepare(
            "INSERT INTO stock_reservations (
                order_id, variant_id, quantity, status, reserved_at, expires_at
             ) VALUES (
                :order_id, :variant_id, :quantity, 'active', NOW(), DATE_ADD(NOW(), INTERVAL {$safeTtl} MINUTE)
             )"
        );
        $stmt->execute([
            'order_id' => $orderId,
            'variant_id' => $variantId,
            'quantity' => $quantity,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @return list<StockReservation>
     */
    public function findByOrderId(int $orderId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, order_id, variant_id, quantity, status, reserved_at,
                    expires_at, released_at, confirmed_at, created_at, updated_at
             FROM stock_reservations
             WHERE order_id = :order_id
             ORDER BY id ASC'
        );
        $stmt->execute(['order_id' => $orderId]);

        return array_map(
            static fn (array $row): StockReservation => StockReservation::fromArray($row),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /**
     * @return list<StockReservation>
     */
    public function lockByOrderIdForUpdate(int $orderId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, order_id, variant_id, quantity, status, reserved_at,
                    expires_at, released_at, confirmed_at, created_at, updated_at
             FROM stock_reservations
             WHERE order_id = :order_id
             ORDER BY variant_id ASC, id ASC
             FOR UPDATE'
        );
        $stmt->execute(['order_id' => $orderId]);

        return array_map(
            static fn (array $row): StockReservation => StockReservation::fromArray($row),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /**
     * @return list<int>
     */
    public function findExpiredActiveOrderIds(int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT order_id
             FROM stock_reservations
             WHERE status = 'active'
               AND expires_at <= NOW()
             ORDER BY order_id ASC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', max(1, min(1000, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Locks expired active reservations for an order using SKIP LOCKED so concurrent
     * expiry workers never double-release the same rows.
     *
     * @return list<StockReservation>
     */
    public function lockExpiredActiveForOrderSkipLocked(int $orderId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, order_id, variant_id, quantity, status, reserved_at,
                    expires_at, released_at, confirmed_at, created_at, updated_at
             FROM stock_reservations
             WHERE order_id = :order_id
               AND status = 'active'
               AND expires_at <= NOW()
             ORDER BY variant_id ASC, id ASC
             FOR UPDATE SKIP LOCKED"
        );
        $stmt->execute(['order_id' => $orderId]);

        return array_map(
            static fn (array $row): StockReservation => StockReservation::fromArray($row),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    public function markConfirmed(int $reservationId, array $allowedPreviousStatuses): bool
    {
        $placeholders = implode(',', array_fill(0, count($allowedPreviousStatuses), '?'));
        $sql = "UPDATE stock_reservations
                SET status = 'confirmed',
                    confirmed_at = NOW()
                WHERE id = ?
                  AND status IN ({$placeholders})
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(array_merge([$reservationId], $allowedPreviousStatuses));

        return $stmt->rowCount() === 1;
    }

    public function markExpired(int $reservationId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE stock_reservations
             SET status = 'expired',
                 released_at = NOW()
             WHERE id = :id
               AND status = 'active'
             LIMIT 1"
        );
        $stmt->execute(['id' => $reservationId]);

        return $stmt->rowCount() === 1;
    }

    public function hasVerifiedPaidPayment(int $orderId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1
             FROM payments
             WHERE order_id = :order_id
               AND status IN ('captured', 'authorized')
               AND signature_verified = 1
             LIMIT 1"
        );
        $stmt->execute(['order_id' => $orderId]);

        return $stmt->fetchColumn() !== false;
    }
}
