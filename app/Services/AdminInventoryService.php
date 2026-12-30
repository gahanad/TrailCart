<?php

declare(strict_types=1);

namespace TrailCart\Services;

use PDO;
use PDOException;
use TrailCart\Repositories\AdminMonitoringRepository;
use TrailCart\Repositories\StockReservationRepository;

class AdminInventoryService
{
    public function __construct(
        private readonly PDO $db,
        private readonly StockReservationRepository $reservations,
        private readonly AdminMonitoringRepository $monitoring
    ) {
    }

    /**
     * Adjusts physical stock_quantity inside a locked transaction.
     * Never allows physical stock below reserved_quantity or direct edits to reserved_quantity.
     *
     * @return array{ok: bool, status: int, message?: string, error?: string}
     */
    public function adjustPhysicalStock(
        int $variantId,
        mixed $newStockRaw,
        string $reason,
        int $adminUserId
    ): array {
        $newStock = $this->parseNonNegativeInt($newStockRaw);
        if ($newStock === null) {
            return ['ok' => false, 'status' => 422, 'error' => 'Physical stock must be a non-negative whole number.'];
        }

        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason, 'UTF-8') < 3 || mb_strlen($cleanReason, 'UTF-8') > 255) {
            return ['ok' => false, 'status' => 422, 'error' => 'Please provide a reason between 3 and 255 characters.'];
        }

        $this->db->beginTransaction();
        try {
            $locked = $this->reservations->lockVariantsForUpdate([$variantId]);
            $variant = $locked[$variantId] ?? null;

            if ($variant === null) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 404, 'error' => 'Product variant not found.'];
            }

            $oldQuantity = (int) $variant['stock_quantity'];
            $reservedQuantity = (int) $variant['reserved_quantity'];

            if ($newStock < $reservedQuantity) {
                $this->db->rollBack();
                return [
                    'ok' => false,
                    'status' => 422,
                    'error' => "Physical stock cannot be lower than reserved stock ({$reservedQuantity}).",
                ];
            }

            if ($newStock === $oldQuantity) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => 'New stock quantity matches the current physical stock.'];
            }

            $stmt = $this->db->prepare(
                'UPDATE product_variants
                 SET stock_quantity = :new_stock
                 WHERE id = :id
                   AND reserved_quantity <= :check_stock
                 LIMIT 1'
            );
            $stmt->execute([
                'id' => $variantId,
                'new_stock' => $newStock,
                'check_stock' => $newStock,
            ]);

            if ($stmt->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 409, 'error' => 'Unable to adjust stock due to concurrent reservation changes.'];
            }

            $this->monitoring->recordInventoryAdjustment(
                $variantId,
                $adminUserId,
                $oldQuantity,
                $newStock,
                $cleanReason
            );

            $this->db->commit();

            return [
                'ok' => true,
                'status' => 200,
                'message' => "Physical stock updated from {$oldQuantity} to {$newStock}.",
            ];
        } catch (PDOException) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            return ['ok' => false, 'status' => 500, 'error' => 'Unable to adjust inventory right now.'];
        }
    }

    private function parseNonNegativeInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || !ctype_digit($trimmed)) {
                return null;
            }
            return (int) $trimmed;
        }

        return null;
    }
}
