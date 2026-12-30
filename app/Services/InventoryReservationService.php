<?php

declare(strict_types=1);

namespace TrailCart\Services;

use PDO;
use PDOException;
use TrailCart\Models\StockReservation;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Repositories\StockReservationRepository;

class InventoryReservationService
{
    public const DEFAULT_TTL_MINUTES = 15;
    private const MAX_DEADLOCK_RETRIES = 3;

    public function __construct(
        private readonly PDO $db,
        private readonly StockReservationRepository $reservations,
        private readonly OrderRepository $orders
    ) {
    }

    /**
     * Locks variants in ascending ID order, validates active status and available stock,
     * and returns authoritative locked rows. Must be called inside an open transaction.
     *
     * @param array<int, int> $variantQuantities Map of [variant_id => quantity]
     * @return array{ok: bool, status: int, error?: string, variants?: array<int, array<string, mixed>>}
     */
    public function lockAndValidateAvailability(array $variantQuantities): array
    {
        ksort($variantQuantities, SORT_NUMERIC);
        $variantIds = array_keys($variantQuantities);
        $locked = $this->reservations->lockVariantsForUpdate($variantIds);

        foreach ($variantQuantities as $variantId => $qty) {
            $row = $locked[$variantId] ?? null;

            if ($row === null) {
                return [
                    'ok' => false,
                    'status' => 404,
                    'error' => 'A selected product variant is no longer available.',
                ];
            }

            if ((int) $row['product_is_active'] !== 1 || (int) $row['variant_is_active'] !== 1) {
                return [
                    'ok' => false,
                    'status' => 409,
                    'error' => "{$row['product_name']} ({$row['variant_name']}) is no longer available.",
                ];
            }

            $available = (int) $row['stock_quantity'] - (int) $row['reserved_quantity'];
            if ($qty <= 0 || $qty > $available) {
                return [
                    'ok' => false,
                    'status' => 409,
                    'error' => $available <= 0
                        ? "{$row['product_name']} ({$row['variant_name']}) is currently out of stock."
                        : "Only {$available} unit(s) of {$row['product_name']} ({$row['variant_name']}) are currently available.",
                ];
            }
        }

        return ['ok' => true, 'status' => 200, 'variants' => $locked];
    }

    /**
     * Reserves stock and writes stock_reservations rows inside an active transaction.
     * Must be called after lockAndValidateAvailability().
     *
     * @param array<int, int> $variantQuantities Map of [variant_id => quantity]
     */
    public function reserveForOrder(
        int $orderId,
        array $variantQuantities,
        int $ttlMinutes = self::DEFAULT_TTL_MINUTES
    ): bool {
        ksort($variantQuantities, SORT_NUMERIC);

        foreach ($variantQuantities as $variantId => $qty) {
            if (!$this->reservations->incrementReserved($variantId, $qty)) {
                return false;
            }
            $this->reservations->create($orderId, $variantId, $qty, $ttlMinutes);
        }

        return true;
    }

    /**
     * Shared idempotent confirmation logic used by BOTH checkout payment verification
     * and Razorpay webhooks. Must be called inside an open DB transaction.
     *
     * Late-payment policy when reservations have already expired/released:
     *   - Lock all target product_variants in ascending variant_id order.
     *   - If sufficient available stock exists for every item, reacquire and deduct
     *     physical stock safely, then mark reservations confirmed.
     *   - If stock is insufficient for any item, NEVER decrement stock below zero;
     *     leave reservations expired/released and return 'manual_resolution' so the
     *     verified payment is preserved and flagged for manual fulfillment/refund.
     *
     * @return 'confirmed'|'reacquired_and_confirmed'|'already_confirmed'|'manual_resolution'
     */
    public function confirmForPaidOrder(int $orderId): string
    {
        $reservations = $this->reservations->lockByOrderIdForUpdate($orderId);

        if ($reservations === []) {
            // Order predates Step 6 reservations; fall back to manual review rather than silent oversell.
            return 'manual_resolution';
        }

        $allConfirmed = true;
        $hasInactiveExpired = false;
        $variantIds = [];

        foreach ($reservations as $res) {
            $variantIds[] = $res->variantId;
            if (!$res->isConfirmed()) {
                $allConfirmed = false;
            }
            if (in_array($res->status, [StockReservation::STATUS_EXPIRED, StockReservation::STATUS_RELEASED], true)) {
                $hasInactiveExpired = true;
            }
        }

        if ($allConfirmed) {
            return 'already_confirmed';
        }

        // Lock all involved product_variants in strict ascending ID order
        $lockedVariants = $this->reservations->lockVariantsForUpdate($variantIds);

        if (!$hasInactiveExpired) {
            // Normal path: active reservations still hold stock
            foreach ($reservations as $res) {
                if ($res->isConfirmed()) {
                    continue;
                }

                if (!$this->reservations->confirmStockDeduction($res->variantId, $res->quantity)) {
                    return 'manual_resolution';
                }

                $this->reservations->markConfirmed($res->id, [StockReservation::STATUS_ACTIVE]);
            }

            return 'confirmed';
        }

        // Late-payment path: verify ALL items can still be fulfilled before deducting any row
        foreach ($reservations as $res) {
            if ($res->isConfirmed()) {
                continue;
            }

            $variant = $lockedVariants[$res->variantId] ?? null;
            if ($variant === null) {
                return 'manual_resolution';
            }

            $physical = (int) $variant['stock_quantity'];
            $reserved = (int) $variant['reserved_quantity'];
            $availableForReacquire = $res->isActive()
                ? ($physical - max(0, $reserved - $res->quantity))
                : ($physical - $reserved);

            if ($availableForReacquire < $res->quantity) {
                return 'manual_resolution';
            }
        }

        // All items have sufficient stock — safely finalize/reacquire
        foreach ($reservations as $res) {
            if ($res->isConfirmed()) {
                continue;
            }

            $deducted = $res->isActive()
                ? $this->reservations->confirmStockDeduction($res->variantId, $res->quantity)
                : $this->reservations->deductAvailablePhysicalStock($res->variantId, $res->quantity);

            if (!$deducted) {
                return 'manual_resolution';
            }

            $this->reservations->markConfirmed(
                $res->id,
                [
                    StockReservation::STATUS_ACTIVE,
                    StockReservation::STATUS_EXPIRED,
                    StockReservation::STATUS_RELEASED,
                ]
            );
        }

        return 'reacquired_and_confirmed';
    }

    /**
     * Expires due unpaid reservations safely across concurrent CLI workers using
     * per-order transactions and SELECT ... FOR UPDATE SKIP LOCKED.
     *
     * @return array{processed_orders: int, expired_reservations: int, released_units: int, skipped_paid: int, errors: int}
     */
    public function expireDueReservations(int $batchLimit = 100): array
    {
        $summary = [
            'processed_orders' => 0,
            'expired_reservations' => 0,
            'released_units' => 0,
            'skipped_paid' => 0,
            'errors' => 0,
        ];

        $orderIds = $this->reservations->findExpiredActiveOrderIds($batchLimit);

        foreach ($orderIds as $orderId) {
            $result = $this->expireOrderWithRetry($orderId);
            if ($result === null) {
                $summary['errors']++;
                continue;
            }

            if ($result['skipped_paid']) {
                $summary['skipped_paid']++;
                continue;
            }

            if ($result['expired'] > 0) {
                $summary['processed_orders']++;
                $summary['expired_reservations'] += $result['expired'];
                $summary['released_units'] += $result['released_units'];
            }
        }

        return $summary;
    }

    /**
     * Retries a callable on transient InnoDB deadlock (1213) or lock wait timeout (1205).
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public static function runWithDeadlockRetry(callable $operation, int $maxRetries = self::MAX_DEADLOCK_RETRIES): mixed
    {
        $attempt = 0;

        while (true) {
            try {
                return $operation();
            } catch (PDOException $e) {
                $mysqlCode = (int) ($e->errorInfo[1] ?? 0);
                $attempt++;

                if (($mysqlCode === 1213 || $mysqlCode === 1205) && $attempt < $maxRetries) {
                    usleep(random_int(15000, 60000) * $attempt);
                    continue;
                }

                throw $e;
            }
        }
    }

    /**
     * @return array{expired: int, released_units: int, skipped_paid: bool}|null
     */
    private function expireOrderWithRetry(int $orderId): ?array
    {
        try {
            return self::runWithDeadlockRetry(function () use ($orderId): array {
                $this->db->beginTransaction();
                try {
                    $order = $this->orders->lockByIdForUpdate($orderId);
                    if ($order === null) {
                        $this->db->commit();
                        return ['expired' => 0, 'released_units' => 0, 'skipped_paid' => false];
                    }

                    // Never expire reservations attached to paid/authorized orders or verified payments
                    if (
                        in_array((string) $order['payment_status'], ['paid', 'authorized'], true)
                        || $this->reservations->hasVerifiedPaidPayment($orderId)
                    ) {
                        $this->db->commit();
                        return ['expired' => 0, 'released_units' => 0, 'skipped_paid' => true];
                    }

                    $due = $this->reservations->lockExpiredActiveForOrderSkipLocked($orderId);
                    if ($due === []) {
                        $this->db->commit();
                        return ['expired' => 0, 'released_units' => 0, 'skipped_paid' => false];
                    }

                    $variantIds = array_map(static fn (StockReservation $r): int => $r->variantId, $due);
                    $this->reservations->lockVariantsForUpdate($variantIds);

                    $expiredCount = 0;
                    $releasedUnits = 0;

                    foreach ($due as $res) {
                        if (!$this->reservations->markExpired($res->id)) {
                            continue;
                        }

                        $this->reservations->decrementReservedOnly($res->variantId, $res->quantity);
                        $expiredCount++;
                        $releasedUnits += $res->quantity;
                    }

                    if ($expiredCount > 0 && (string) $order['order_status'] === 'pending') {
                        $this->orders->updateStatuses($orderId, (string) $order['payment_status'], 'cancelled');
                    }

                    $this->db->commit();

                    return [
                        'expired' => $expiredCount,
                        'released_units' => $releasedUnits,
                        'skipped_paid' => false,
                    ];
                } catch (PDOException $e) {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                    throw $e;
                }
            });
        } catch (PDOException $e) {
            $this->logExpiryError($orderId, (int) ($e->errorInfo[1] ?? 0));
            return null;
        }
    }

    private function logExpiryError(int $orderId, int $mysqlCode): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir) || !is_writable($logDir)) {
            return;
        }

        $line = sprintf("[%s] RESERVATION_EXPIRY_ERROR order_id=%d mysql_code=%d\n", date('Y-m-d H:i:s'), $orderId, $mysqlCode);
        @file_put_contents($logDir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
