<?php

declare(strict_types=1);

namespace TrailCart\Repositories;

use PDO;

class OrderRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array{
     *     user_id: int,
     *     order_number: string,
     *     subtotal: string,
     *     total_amount: string,
     *     currency: string,
     *     shipping_name: string,
     *     shipping_phone: string,
     *     shipping_address_line: string,
     *     shipping_city: string,
     *     shipping_state: string,
     *     shipping_postal_code: string
     * } $data
     */
    public function createOrder(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO orders (
                user_id, order_number, subtotal, total_amount, currency,
                shipping_name, shipping_phone, shipping_address_line,
                shipping_city, shipping_state, shipping_postal_code,
                payment_status, order_status
             ) VALUES (
                :user_id, :order_number, :subtotal, :total_amount, :currency,
                :shipping_name, :shipping_phone, :shipping_address_line,
                :shipping_city, :shipping_state, :shipping_postal_code,
                'pending', 'pending'
             )"
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array{
     *     order_id: int,
     *     variant_id: int,
     *     product_name: string,
     *     variant_name: string,
     *     sku: string,
     *     unit_price: string,
     *     quantity: int,
     *     line_total: string
     * } $data
     */
    public function createOrderItem(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO order_items (
                order_id, variant_id, product_name, variant_name,
                sku, unit_price, quantity, line_total
             ) VALUES (
                :order_id, :variant_id, :product_name, :variant_name,
                :sku, :unit_price, :quantity, :line_total
             )'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByOrderNumber(string $orderNumber): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_id, order_number, subtotal, total_amount, currency,
                    shipping_name, shipping_phone, shipping_address_line,
                    shipping_city, shipping_state, shipping_postal_code,
                    payment_status, order_status, ga4_purchase_sent_at, created_at, updated_at
             FROM orders
             WHERE order_number = :order_number
             LIMIT 1'
        );
        $stmt->execute(['order_number' => $orderNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_id, order_number, subtotal, total_amount, currency,
                    shipping_name, shipping_phone, shipping_address_line,
                    shipping_city, shipping_state, shipping_postal_code,
                    payment_status, order_status, ga4_purchase_sent_at, created_at, updated_at
             FROM orders
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lockByIdForUpdate(int $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_id, order_number, subtotal, total_amount, currency,
                    shipping_name, shipping_phone, shipping_address_line,
                    shipping_city, shipping_state, shipping_postal_code,
                    payment_status, order_status, ga4_purchase_sent_at, created_at, updated_at
             FROM orders
             WHERE id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getOrderItems(int $orderId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, order_id, variant_id, product_name, variant_name,
                    sku, unit_price, quantity, line_total, created_at
             FROM order_items
             WHERE order_id = :order_id
             ORDER BY id ASC'
        );
        $stmt->execute(['order_id' => $orderId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateStatuses(int $orderId, string $paymentStatus, string $orderStatus): void
    {
        $stmt = $this->db->prepare(
            'UPDATE orders
             SET payment_status = :payment_status,
                 order_status = :order_status
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $orderId,
            'payment_status' => $paymentStatus,
            'order_status' => $orderStatus,
        ]);
    }

    /**
     * Atomically marks a verified paid order as having emitted its GA4 purchase event.
     *
     * Uses a conditional UPDATE so InnoDB row-level locking guarantees at most one
     * caller wins even under concurrent requests or repeated page refreshes.
     */
    public function claimPurchaseAnalyticsEvent(int $orderId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE orders
             SET ga4_purchase_sent_at = NOW()
             WHERE id = :id
               AND user_id = :user_id
               AND payment_status = 'paid'
               AND ga4_purchase_sent_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([
            'id' => $orderId,
            'user_id' => $userId,
        ]);

        return $stmt->rowCount() === 1;
    }
}
