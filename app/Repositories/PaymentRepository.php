<?php

declare(strict_types=1);

namespace TrailCart\Repositories;

use PDO;
use PDOException;

class PaymentRepository
{
    public const GATEWAY_RAZORPAY = 'razorpay';

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findLatestByOrderId(int $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, order_id, gateway, gateway_order_id, gateway_payment_id,
                    amount, currency, status, signature_verified, created_at, updated_at
             FROM payments
             WHERE order_id = :order_id
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute(['order_id' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findReusablePendingByOrderId(int $orderId, string $gateway = self::GATEWAY_RAZORPAY): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT id, order_id, gateway, gateway_order_id, gateway_payment_id,
                    amount, currency, status, signature_verified, created_at, updated_at
             FROM payments
             WHERE order_id = :order_id
               AND gateway = :gateway
               AND gateway_order_id IS NOT NULL
               AND status IN ('created', 'pending')
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute([
            'order_id' => $orderId,
            'gateway' => $gateway,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByGatewayOrderId(string $gateway, string $gatewayOrderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, order_id, gateway, gateway_order_id, gateway_payment_id,
                    amount, currency, status, signature_verified, created_at, updated_at
             FROM payments
             WHERE gateway = :gateway
               AND gateway_order_id = :gateway_order_id
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([
            'gateway' => $gateway,
            'gateway_order_id' => $gatewayOrderId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByGatewayPaymentId(string $gateway, string $gatewayPaymentId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, order_id, gateway, gateway_order_id, gateway_payment_id,
                    amount, currency, status, signature_verified, created_at, updated_at
             FROM payments
             WHERE gateway = :gateway
               AND gateway_payment_id = :gateway_payment_id
             LIMIT 1'
        );
        $stmt->execute([
            'gateway' => $gateway,
            'gateway_payment_id' => $gatewayPaymentId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function createPaymentAttempt(
        int $orderId,
        string $gateway,
        ?string $gatewayOrderId,
        string $amount,
        string $currency,
        string $status = 'created'
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO payments (
                order_id, gateway, gateway_order_id, gateway_payment_id,
                amount, currency, status, signature_verified
             ) VALUES (
                :order_id, :gateway, :gateway_order_id, NULL,
                :amount, :currency, :status, 0
             )'
        );
        $stmt->execute([
            'order_id' => $orderId,
            'gateway' => $gateway,
            'gateway_order_id' => $gatewayOrderId,
            'amount' => $amount,
            'currency' => $currency,
            'status' => $status,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function updatePaymentOutcome(
        int $paymentId,
        ?string $gatewayPaymentId,
        string $status,
        bool $signatureVerified
    ): void {
        $stmt = $this->db->prepare(
            'UPDATE payments
             SET gateway_payment_id = COALESCE(:gateway_payment_id, gateway_payment_id),
                 status = :status,
                 signature_verified = :signature_verified
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $paymentId,
            'gateway_payment_id' => $gatewayPaymentId,
            'status' => $status,
            'signature_verified' => $signatureVerified ? 1 : 0,
        ]);
    }

    /**
     * Inserts a webhook event for idempotent processing.
     * Returns null when (gateway, event_id) already exists (duplicate delivery).
     */
    public function recordWebhookEvent(
        string $gateway,
        string $eventId,
        string $eventType,
        string $rawPayload
    ): ?int {
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO webhook_events (
                    gateway, event_id, event_type, payload, processing_status, received_at
                 ) VALUES (
                    :gateway, :event_id, :event_type, :payload, 'received', NOW()
                 )"
            );
            $stmt->execute([
                'gateway' => $gateway,
                'event_id' => $eventId,
                'event_type' => $eventType,
                'payload' => $rawPayload,
            ]);

            return (int) $this->db->lastInsertId();
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findWebhookEvent(string $gateway, string $eventId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, gateway, event_id, event_type, processing_status, received_at, processed_at, error_message
             FROM webhook_events
             WHERE gateway = :gateway
               AND event_id = :event_id
             LIMIT 1'
        );
        $stmt->execute([
            'gateway' => $gateway,
            'event_id' => $eventId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function updateWebhookEventStatus(int $id, string $status, ?string $errorMessage = null): void
    {
        $isTerminal = in_array($status, ['processed', 'failed', 'ignored'], true);
        $stmt = $this->db->prepare(
            $isTerminal
                ? 'UPDATE webhook_events SET processing_status = :status, processed_at = NOW(), error_message = :error_message WHERE id = :id LIMIT 1'
                : 'UPDATE webhook_events SET processing_status = :status, error_message = :error_message WHERE id = :id LIMIT 1'
        );
        $stmt->execute([
            'id' => $id,
            'status' => $status,
            'error_message' => $errorMessage,
        ]);
    }
}
