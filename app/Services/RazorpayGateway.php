<?php

declare(strict_types=1);

namespace TrailCart\Services;

class RazorpayGateway implements PaymentGatewayInterface
{
    private string $keyId;
    private string $keySecret;
    private string $webhookSecret;
    private string $apiBase;
    private int $timeoutSeconds;
    private int $connectTimeoutSeconds;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config)
    {
        $this->keyId = trim((string) ($config['key_id'] ?? ''));
        $this->keySecret = trim((string) ($config['key_secret'] ?? ''));
        $this->webhookSecret = trim((string) ($config['webhook_secret'] ?? ''));
        $this->apiBase = rtrim((string) ($config['api_base'] ?? 'https://api.razorpay.com/v1'), '/');
        $this->timeoutSeconds = max(3, (int) ($config['timeout_seconds'] ?? 15));
        $this->connectTimeoutSeconds = max(2, (int) ($config['connect_timeout_seconds'] ?? 10));
    }

    public function isConfigured(): bool
    {
        return $this->keyId !== ''
            && $this->keySecret !== ''
            && str_starts_with($this->keyId, 'rzp_test_');
    }

    public function getPublicKeyId(): string
    {
        return str_starts_with($this->keyId, 'rzp_test_') ? $this->keyId : '';
    }

    /**
     * @param array<string, string|int> $notes
     * @return array{ok: bool, id?: string, amount?: int, currency?: string, status?: string, error?: string}
     */
    public function createOrder(
        int $amountPaise,
        string $currency,
        string $receipt,
        array $notes = []
    ): array {
        $configError = $this->validateApiCredentials();
        if ($configError !== null) {
            return ['ok' => false, 'error' => $configError];
        }

        if ($amountPaise <= 0 || strtoupper($currency) !== 'INR') {
            return ['ok' => false, 'error' => 'Invalid payment amount or currency.'];
        }

        $payload = [
            'amount' => $amountPaise,
            'currency' => 'INR',
            'receipt' => substr($receipt, 0, 40),
        ];

        if ($notes !== []) {
            $payload['notes'] = $notes;
        }

        $response = $this->request('POST', '/orders', $payload);
        if (!$response['ok']) {
            return ['ok' => false, 'error' => $response['error']];
        }

        $data = $response['data'];
        if (
            !isset($data['id'], $data['amount'], $data['currency'])
            || !is_string($data['id'])
            || !str_starts_with($data['id'], 'order_')
        ) {
            return ['ok' => false, 'error' => 'Received an invalid order response from Razorpay.'];
        }

        return [
            'ok' => true,
            'id' => $data['id'],
            'amount' => (int) $data['amount'],
            'currency' => (string) $data['currency'],
            'status' => (string) ($data['status'] ?? 'created'),
        ];
    }

    /**
     * @return array{ok: bool, id?: string, order_id?: string, amount?: int, currency?: string, status?: string, error?: string}
     */
    public function fetchPayment(string $paymentId): array
    {
        $configError = $this->validateApiCredentials();
        if ($configError !== null) {
            return ['ok' => false, 'error' => $configError];
        }

        if (!preg_match('/^pay_[A-Za-z0-9]+$/', $paymentId)) {
            return ['ok' => false, 'error' => 'Invalid Razorpay payment identifier.'];
        }

        $response = $this->request('GET', '/payments/' . rawurlencode($paymentId));
        if (!$response['ok']) {
            return ['ok' => false, 'error' => $response['error']];
        }

        $data = $response['data'];
        if (
            !isset($data['id'], $data['order_id'], $data['amount'], $data['currency'], $data['status'])
            || !is_string($data['id'])
            || !is_string($data['order_id'])
        ) {
            return ['ok' => false, 'error' => 'Received an invalid payment response from Razorpay.'];
        }

        return [
            'ok' => true,
            'id' => $data['id'],
            'order_id' => $data['order_id'],
            'amount' => (int) $data['amount'],
            'currency' => (string) $data['currency'],
            'status' => (string) $data['status'],
        ];
    }

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        if (
            !$this->isConfigured()
            || $orderId === ''
            || $paymentId === ''
            || $signature === ''
        ) {
            return false;
        }

        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $this->keySecret);

        return hash_equals($expected, $signature);
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        if ($this->webhookSecret === '' || $rawBody === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $this->webhookSecret);

        return hash_equals($expected, $signature);
    }

    private function validateApiCredentials(): ?string
    {
        if ($this->keyId === '' || $this->keySecret === '') {
            return 'Razorpay TEST credentials are not configured in .env.';
        }

        if (str_starts_with($this->keyId, 'rzp_live_')) {
            return 'Live Razorpay keys are strictly disabled. Configure rzp_test_ credentials only.';
        }

        if (!str_starts_with($this->keyId, 'rzp_test_')) {
            return 'Invalid Razorpay Key ID format. Expected a TEST key starting with rzp_test_.';
        }

        return null;
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        if (!extension_loaded('curl')) {
            return ['ok' => false, 'error' => 'The PHP cURL extension is required for Razorpay API requests.'];
        }

        $ch = curl_init($this->apiBase . $path);
        if ($ch === false) {
            return ['ok' => false, 'error' => 'Unable to initialize payment gateway request.'];
        }

        $headers = ['Accept: application/json'];
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, $this->keyId . ':' . $this->keySecret);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $this->connectTimeoutSeconds);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeoutSeconds);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

        if ($payload !== null) {
            $encoded = json_encode($payload);
            if ($encoded === false) {
                curl_close($ch);
                return ['ok' => false, 'error' => 'Unable to encode payment request payload.'];
            }
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, $encoded);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $rawBody = curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawBody === false || $curlErrno !== 0) {
            $this->logGatewayError($method . ' ' . $path, 'curl_errno=' . $curlErrno);
            return ['ok' => false, 'error' => 'Unable to reach Razorpay right now. Please try again.'];
        }

        $decoded = json_decode((string) $rawBody, true);
        if (!is_array($decoded)) {
            $this->logGatewayError($method . ' ' . $path, 'http=' . $httpCode . ' invalid_json');
            return ['ok' => false, 'error' => 'Received an invalid response from Razorpay.'];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $this->logGatewayError($method . ' ' . $path, 'http=' . $httpCode);
            return ['ok' => false, 'error' => 'Razorpay could not process the request. Please try again.'];
        }

        return ['ok' => true, 'data' => $decoded];
    }

    private function logGatewayError(string $context, string $code): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir) || !is_writable($logDir)) {
            return;
        }

        $line = sprintf("[%s] RAZORPAY_API_ERROR (%s): %s\n", date('Y-m-d H:i:s'), $context, $code);
        @file_put_contents($logDir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
