<?php

declare(strict_types=1);

namespace TrailCart\Services;

use PDO;
use PDOException;
use TrailCart\Repositories\AdminMonitoringRepository;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Repositories\StockReservationRepository;

class AdminOrderService
{
    /**
     * Explicit allowed administrative order-status transitions.
     * Note: pending -> confirmed is intentionally disallowed for admins because
     * confirmation requires verified payment + confirmed inventory reservation.
     *
     * @var array<string, list<string>>
     */
    public const ALLOWED_TRANSITIONS = [
        'pending' => ['cancelled'],
        'confirmed' => ['processing', 'cancelled'],
        'processing' => ['shipped', 'cancelled'],
        'shipped' => ['delivered'],
        'delivered' => [],
        'cancelled' => [],
        'manual_resolution' => ['cancelled'],
    ];

    public function __construct(
        private readonly PDO $db,
        private readonly OrderRepository $orders,
        private readonly StockReservationRepository $reservations,
        private readonly AdminMonitoringRepository $monitoring
    ) {
    }

    /**
     * @return list<string>
     */
    public function allowedNextStatuses(string $currentStatus, string $paymentStatus): array
    {
        $candidates = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];

        // Never allow cancelling a paid order via simple status form (refunds are out of scope)
        if ($currentStatus === 'pending' && in_array($paymentStatus, ['paid', 'authorized'], true)) {
            return [];
        }

        return $candidates;
    }

    /**
     * Safely transitions an order's operational status inside a transaction with row locking.
     * Never modifies payment_status or payment records.
     *
     * @return array{ok: bool, status: int, message?: string, error?: string}
     */
    public function transitionOrderStatus(
        int $orderId,
        string $newStatus,
        int $adminUserId,
        ?string $note = null
    ): array {
        $target = trim($newStatus);

        if (!array_key_exists($target, self::ALLOWED_TRANSITIONS)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid target order status.'];
        }

        $this->db->beginTransaction();
        try {
            $order = $this->orders->lockByIdForUpdate($orderId);
            if ($order === null) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 404, 'error' => 'Order not found.'];
            }

            $currentStatus = (string) $order['order_status'];
            $paymentStatus = (string) $order['payment_status'];

            if ($currentStatus === $target) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => 'Order is already in that status.'];
            }

            $allowed = $this->allowedNextStatuses($currentStatus, $paymentStatus);
            if (!in_array($target, $allowed, true)) {
                $this->db->rollBack();
                return [
                    'ok' => false,
                    'status' => 422,
                    'error' => "Transition from '{$currentStatus}' to '{$target}' is not permitted.",
                ];
            }

            // If cancelling an unpaid pending order, release any active reservation holds atomically
            if ($currentStatus === 'pending' && $target === 'cancelled') {
                $resList = $this->reservations->lockByOrderIdForUpdate($orderId);
                $variantIds = array_map(static fn ($r): int => $r->variantId, $resList);
                if ($variantIds !== []) {
                    $this->reservations->lockVariantsForUpdate($variantIds);
                }

                foreach ($resList as $res) {
                    if (!$res->isActive()) {
                        continue;
                    }
                    $stmt = $this->db->prepare(
                        "UPDATE stock_reservations SET status = 'released', released_at = NOW() WHERE id = :id AND status = 'active' LIMIT 1"
                    );
                    $stmt->execute(['id' => $res->id]);
                    if ($stmt->rowCount() === 1) {
                        $this->reservations->decrementReservedOnly($res->variantId, $res->quantity);
                    }
                }
            }

            // Preserve existing payment_status untouched
            $this->orders->updateStatuses($orderId, $paymentStatus, $target);
            $this->monitoring->recordOrderStatusHistory($orderId, $adminUserId, $currentStatus, $target, $note);

            $this->db->commit();

            return [
                'ok' => true,
                'status' => 200,
                'message' => "Order status updated from {$currentStatus} to {$target}.",
            ];
        } catch (PDOException) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            return ['ok' => false, 'status' => 500, 'error' => 'Unable to update order status right now.'];
        }
    }
}
