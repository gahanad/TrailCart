<?php

declare(strict_types=1);

namespace TrailCart\Services;

interface PaymentGatewayInterface
{
    public function isConfigured(): bool;

    public function getPublicKeyId(): string;

    /**
     * Creates a Razorpay order in the smallest currency unit (paise for INR).
     *
     * @param array<string, string|int> $notes
     * @return array{ok: bool, id?: string, amount?: int, currency?: string, status?: string, error?: string}
     */
    public function createOrder(
        int $amountPaise,
        string $currency,
        string $receipt,
        array $notes = []
    ): array;

    /**
     * Retrieves authoritative payment details from Razorpay.
     *
     * @return array{ok: bool, id?: string, order_id?: string, amount?: int, currency?: string, status?: string, error?: string}
     */
    public function fetchPayment(string $paymentId): array;

    /**
     * Verifies HMAC-SHA256(razorpay_order_id + "|" + razorpay_payment_id, RAZORPAY_KEY_SECRET).
     */
    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool;

    /**
     * Verifies HMAC-SHA256(rawWebhookBody, RAZORPAY_WEBHOOK_SECRET).
     */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool;
}
