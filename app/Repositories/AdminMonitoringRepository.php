<?php

declare(strict_types=1);

namespace TrailCart\Repositories;

use PDO;

class AdminMonitoringRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Fetches operational dashboard metrics using 3 compact aggregate queries (no N+1).
     * Never reads customer passwords, session tokens, or payment secrets.
     *
     * @return array<string, int>
     */
    public function getDashboardMetrics(): array
    {
        $orderRow = $this->db->query(
            "SELECT COUNT(*) AS total_orders,
                    COALESCE(SUM(CASE WHEN order_status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_orders,
                    COALESCE(SUM(CASE WHEN order_status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed_orders,
                    COALESCE(SUM(CASE WHEN order_status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_orders,
                    COALESCE(SUM(CASE WHEN order_status = 'manual_resolution' THEN 1 ELSE 0 END), 0) AS manual_resolution_orders
             FROM orders"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $paymentRow = $this->db->query(
            "SELECT COALESCE(SUM(CASE WHEN status = 'captured' AND signature_verified = 1 THEN 1 ELSE 0 END), 0) AS successful_payments,
                    COALESCE(SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END), 0) AS failed_payments
             FROM payments"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $reservationRow = $this->db->query(
            "SELECT COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_reservations,
                    COALESCE(SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END), 0) AS expired_reservations
             FROM stock_reservations"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total_orders' => (int) ($orderRow['total_orders'] ?? 0),
            'pending_orders' => (int) ($orderRow['pending_orders'] ?? 0),
            'confirmed_orders' => (int) ($orderRow['confirmed_orders'] ?? 0),
            'cancelled_orders' => (int) ($orderRow['cancelled_orders'] ?? 0),
            'manual_resolution_orders' => (int) ($orderRow['manual_resolution_orders'] ?? 0),
            'successful_payments' => (int) ($paymentRow['successful_payments'] ?? 0),
            'failed_payments' => (int) ($paymentRow['failed_payments'] ?? 0),
            'active_reservations' => (int) ($reservationRow['active_reservations'] ?? 0),
            'expired_reservations' => (int) ($reservationRow['expired_reservations'] ?? 0),
        ];
    }

    /**
     * @param array<string, string> $filters
     * @return list<array<string, mixed>>
     */
    public function listOrders(array $filters, int $limit = 15, int $offset = 0): array
    {
        [$whereSql, $params] = $this->buildOrderFilters($filters);

        $sql = "SELECT o.id, o.order_number, o.total_amount, o.currency,
                       o.payment_status, o.order_status, o.created_at,
                       u.name AS customer_name, u.email AS customer_email
                FROM orders o
                INNER JOIN users u ON u.id = o.user_id
                {$whereSql}
                ORDER BY o.created_at DESC, o.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string, string> $filters
     */
    public function countOrders(array $filters): int
    {
        [$whereSql, $params] = $this->buildOrderFilters($filters);

        $sql = "SELECT COUNT(*)
                FROM orders o
                {$whereSql}";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findOrderWithCustomerById(int $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT o.id, o.user_id, o.order_number, o.subtotal, o.total_amount, o.currency,
                    o.shipping_name, o.shipping_phone, o.shipping_address_line,
                    o.shipping_city, o.shipping_state, o.shipping_postal_code,
                    o.payment_status, o.order_status, o.created_at, o.updated_at,
                    u.name AS customer_name, u.email AS customer_email, u.is_active AS customer_is_active
             FROM orders o
             INNER JOIN users u ON u.id = o.user_id
             WHERE o.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getOrderPayments(int $orderId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, gateway, gateway_order_id, gateway_payment_id, amount,
                    currency, status, signature_verified, created_at, updated_at
             FROM payments
             WHERE order_id = :order_id
             ORDER BY id DESC'
        );
        $stmt->execute(['order_id' => $orderId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getOrderReservations(int $orderId): array
    {
        $stmt = $this->db->prepare(
            'SELECT sr.id, sr.variant_id, sr.quantity, sr.status,
                    sr.reserved_at, sr.expires_at, sr.released_at, sr.confirmed_at,
                    pv.sku, pv.variant_name, p.name AS product_name
             FROM stock_reservations sr
             INNER JOIN product_variants pv ON pv.id = sr.variant_id
             INNER JOIN products p ON p.id = pv.product_id
             WHERE sr.order_id = :order_id
             ORDER BY sr.id ASC'
        );
        $stmt->execute(['order_id' => $orderId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getOrderStatusHistory(int $orderId): array
    {
        $stmt = $this->db->prepare(
            'SELECT h.id, h.old_status, h.new_status, h.note, h.created_at,
                    u.name AS admin_name
             FROM order_status_history h
             LEFT JOIN users u ON u.id = h.changed_by_user_id
             WHERE h.order_id = :order_id
             ORDER BY h.id DESC'
        );
        $stmt->execute(['order_id' => $orderId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function recordOrderStatusHistory(
        int $orderId,
        int $adminUserId,
        string $oldStatus,
        string $newStatus,
        ?string $note
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO order_status_history (order_id, changed_by_user_id, old_status, new_status, note)
             VALUES (:order_id, :admin_user_id, :old_status, :new_status, :note)'
        );
        $stmt->execute([
            'order_id' => $orderId,
            'admin_user_id' => $adminUserId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'note' => $note !== null && trim($note) !== '' ? substr(trim($note), 0, 255) : null,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listInventoryVariants(): array
    {
        $stmt = $this->db->query(
            'SELECT pv.id, pv.product_id, pv.sku, pv.variant_name, pv.price,
                    pv.stock_quantity, pv.reserved_quantity,
                    (pv.stock_quantity - pv.reserved_quantity) AS available_stock,
                    pv.is_active AS variant_is_active,
                    p.name AS product_name, p.slug AS product_slug,
                    p.is_active AS product_is_active
             FROM product_variants pv
             INNER JOIN products p ON p.id = pv.product_id
             ORDER BY p.name ASC, pv.id ASC'
        );

        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findInventoryVariantById(int $variantId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT pv.id, pv.product_id, pv.sku, pv.variant_name, pv.price,
                    pv.stock_quantity, pv.reserved_quantity,
                    (pv.stock_quantity - pv.reserved_quantity) AS available_stock,
                    pv.is_active AS variant_is_active,
                    p.name AS product_name, p.slug AS product_slug,
                    p.is_active AS product_is_active
             FROM product_variants pv
             INNER JOIN products p ON p.id = pv.product_id
             WHERE pv.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $variantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getVariantReservations(int $variantId): array
    {
        $stmt = $this->db->prepare(
            'SELECT sr.id, sr.order_id, sr.quantity, sr.status,
                    sr.reserved_at, sr.expires_at, sr.released_at, sr.confirmed_at,
                    o.order_number, o.order_status, o.payment_status
             FROM stock_reservations sr
             INNER JOIN orders o ON o.id = sr.order_id
             WHERE sr.variant_id = :variant_id
             ORDER BY sr.id DESC
             LIMIT 50'
        );
        $stmt->execute(['variant_id' => $variantId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getVariantAdjustments(int $variantId): array
    {
        $stmt = $this->db->prepare(
            'SELECT ia.id, ia.old_quantity, ia.new_quantity, ia.reason, ia.created_at,
                    u.name AS admin_name
             FROM inventory_adjustments ia
             INNER JOIN users u ON u.id = ia.admin_user_id
             WHERE ia.variant_id = :variant_id
             ORDER BY ia.id DESC
             LIMIT 50'
        );
        $stmt->execute(['variant_id' => $variantId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function recordInventoryAdjustment(
        int $variantId,
        int $adminUserId,
        int $oldQuantity,
        int $newQuantity,
        string $reason
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO inventory_adjustments (variant_id, admin_user_id, old_quantity, new_quantity, reason)
             VALUES (:variant_id, :admin_user_id, :old_quantity, :new_quantity, :reason)'
        );
        $stmt->execute([
            'variant_id' => $variantId,
            'admin_user_id' => $adminUserId,
            'old_quantity' => $oldQuantity,
            'new_quantity' => $newQuantity,
            'reason' => substr(trim($reason), 0, 255),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listReservations(?string $status, int $limit = 20, int $offset = 0): array
    {
        $where = '';
        $params = [];

        if ($status !== null && in_array($status, ['active', 'confirmed', 'released', 'expired'], true)) {
            $where = 'WHERE sr.status = :status';
            $params['status'] = $status;
        }

        $sql = "SELECT sr.id, sr.order_id, sr.variant_id, sr.quantity, sr.status,
                       sr.reserved_at, sr.expires_at, sr.released_at, sr.confirmed_at,
                       o.order_number, o.order_status, o.payment_status,
                       pv.sku, pv.variant_name, p.name AS product_name
                FROM stock_reservations sr
                INNER JOIN orders o ON o.id = sr.order_id
                INNER JOIN product_variants pv ON pv.id = sr.variant_id
                INNER JOIN products p ON p.id = pv.product_id
                {$where}
                ORDER BY sr.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countReservations(?string $status): int
    {
        if ($status !== null && in_array($status, ['active', 'confirmed', 'released', 'expired'], true)) {
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM stock_reservations WHERE status = :status');
            $stmt->execute(['status' => $status]);
            return (int) $stmt->fetchColumn();
        }

        return (int) $this->db->query('SELECT COUNT(*) FROM stock_reservations')->fetchColumn();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPayments(?string $status, int $limit = 20, int $offset = 0): array
    {
        $allowed = ['created', 'pending', 'authorized', 'captured', 'failed', 'refunded', 'partially_refunded'];
        $where = '';
        $params = [];

        if ($status !== null && in_array($status, $allowed, true)) {
            $where = 'WHERE pay.status = :status';
            $params['status'] = $status;
        }

        $sql = "SELECT pay.id, pay.order_id, pay.gateway, pay.gateway_order_id,
                       pay.gateway_payment_id, pay.amount, pay.currency,
                       pay.status, pay.signature_verified, pay.created_at, pay.updated_at,
                       o.order_number, o.order_status
                FROM payments pay
                INNER JOIN orders o ON o.id = pay.order_id
                {$where}
                ORDER BY pay.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countPayments(?string $status): int
    {
        $allowed = ['created', 'pending', 'authorized', 'captured', 'failed', 'refunded', 'partially_refunded'];
        if ($status !== null && in_array($status, $allowed, true)) {
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM payments WHERE status = :status');
            $stmt->execute(['status' => $status]);
            return (int) $stmt->fetchColumn();
        }

        return (int) $this->db->query('SELECT COUNT(*) FROM payments')->fetchColumn();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listWebhookEvents(?string $status, ?string $eventType, int $limit = 20, int $offset = 0): array
    {
        [$whereSql, $params] = $this->buildWebhookFilters($status, $eventType);

        $sql = "SELECT id, gateway, event_id, event_type, processing_status,
                       received_at, processed_at, error_message
                FROM webhook_events
                {$whereSql}
                ORDER BY id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countWebhookEvents(?string $status, ?string $eventType): int
    {
        [$whereSql, $params] = $this->buildWebhookFilters($status, $eventType);

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM webhook_events {$whereSql}");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<string>
     */
    public function getDistinctWebhookEventTypes(): array
    {
        $stmt = $this->db->query('SELECT DISTINCT event_type FROM webhook_events ORDER BY event_type ASC');

        return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    }

    /**
     * @param array<string, string> $filters
     * @return array{0: string, 1: array<string, string>}
     */
    private function buildOrderFilters(array $filters): array
    {
        $clauses = [];
        $params = [];

        $allowedOrderStatuses = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'manual_resolution'];
        $allowedPaymentStatuses = ['pending', 'authorized', 'paid', 'failed', 'refunded', 'partially_refunded'];

        if (isset($filters['order_status']) && in_array($filters['order_status'], $allowedOrderStatuses, true)) {
            $clauses[] = 'o.order_status = :order_status';
            $params['order_status'] = $filters['order_status'];
        }

        if (isset($filters['payment_status']) && in_array($filters['payment_status'], $allowedPaymentStatuses, true)) {
            $clauses[] = 'o.payment_status = :payment_status';
            $params['payment_status'] = $filters['payment_status'];
        }

        if (isset($filters['order_number']) && trim($filters['order_number']) !== '') {
            $clauses[] = 'o.order_number LIKE :order_number';
            $params['order_number'] = '%' . trim($filters['order_number']) . '%';
        }

        if (isset($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_from']) === 1) {
            $clauses[] = 'o.created_at >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }

        if (isset($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_to']) === 1) {
            $clauses[] = 'o.created_at <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        return [$clauses !== [] ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private function buildWebhookFilters(?string $status, ?string $eventType): array
    {
        $clauses = [];
        $params = [];

        $allowedStatuses = ['received', 'processing', 'processed', 'failed', 'ignored'];
        if ($status !== null && in_array($status, $allowedStatuses, true)) {
            $clauses[] = 'processing_status = :status';
            $params['status'] = $status;
        }

        if ($eventType !== null && trim($eventType) !== '' && strlen($eventType) <= 100) {
            $clauses[] = 'event_type = :event_type';
            $params['event_type'] = trim($eventType);
        }

        return [$clauses !== [] ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }
}
